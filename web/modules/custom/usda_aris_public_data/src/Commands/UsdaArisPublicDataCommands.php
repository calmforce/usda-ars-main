<?php

namespace Drupal\usda_aris_public_data\Commands;

use Drush\Commands\DrushCommands;
use Drupal\migrate_plus\Entity\Migration;
use Drupal\migrate_tools\MigrateExecutable;
use Drupal\migrate\MigrateMessage;
use Drupal\usda_aris_public_data\DrushEchoMigrateMessage;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\migrate\Plugin\MigrationInterface as CoreMigrationInterface;
use Drupal\search_api\IndexInterface;
use Drupal\search_api\Entity\Index as SearchApiIndex;
use Drupal\search_api_solr\Plugin\search_api\backend\SearchApiSolrBackend;
use Drupal\Core\Database\Connection;
use Drupal;

/**
 * Drush commands for USDA ARIS Public Data utilities.
 */
class UsdaArisPublicDataCommands extends DrushCommands {

  /**
   * Purge Search API items for a given index/datasource and reseed via
   * migrations.
   *
   * Arguments:
   *  index_id: Search API index id (e.g., aris_public_data)
   *  datasource: Datasource id (e.g., aris:aris_people)
   *
   * Options:
   *  --initial: Migration ID for initial load (default: aris_people)
   *  --update: Migration ID for update run (default: aris_people_update)
   *  --simulate: If set, simulate migration runs (no changes)
   *  --reset-idmap: If set, destroy the id map/messages tables for the
   *    specified initial and update migrations before running them
   *    (schema will be recreated automatically on import)
   *  --reset-status: If set, reset the migration status to IDLE before
   *    running (useful if a previous run left the migration in a busy
   *    state)
   *  --feedback: Integer. Emit a progress line every N items (default: 50),
   *    similar to drush mim. Lower numbers are noisier.
   *
   * Example:
   *  drush usda-aris:reseed-search-api aris_public_data aris:aris_people
   *  --initial=aris_people --update=aris_people_update
   *
   * @command usda-aris:reseed-search-api
   * @aliases uarsa:reseed
   * @usage drush usda-aris:reseed-search-api aris_public_data aris:aris_people
   */
  public function reseedSearchApi(string $index_id, string $datasource, array $options = [
    'initial' => 'aris_people',
    'update' => 'aris_people_update',
    'simulate' => FALSE,
    'reset-idmap' => FALSE,
    'reset-status' => FALSE,
    'feedback' => 50,
  ]) : void {
    $initial = $options['initial'] ?? 'aris_people';
    $update = $options['update'] ?? 'aris_people_update';
    $simulate = (bool) ($options['simulate'] ?? FALSE);
    $reset_idmap = (bool) ($options['reset-idmap'] ?? FALSE);
    $reset_status = (bool) ($options['reset-status'] ?? FALSE);
    $feedback_every = (int) ($options['feedback'] ?? 50);
    if ($feedback_every < 1) {
      $feedback_every = 50;
    }

    $this->io()->writeln("Index: <info>{$index_id}</info>, Datasource: <info>{$datasource}</info>");
    $this->io()->writeln("Initial migration: <info>{$initial}</info>, Update migration: <info>{$update}</info>");

    if (!$this->io()->confirm('This will DELETE all rows from search_api_item for the given index/datasource and then run the specified migrations. Continue?')) {
      $this->io()->warning('Aborted by user.');
      return;
    }

    // Purge rows from search_api_item.
    $deleted = \Drupal::database()
      ->delete('search_api_item')
      ->condition('index_id', $index_id)
      ->condition('datasource', $datasource)
      ->execute();
    $this->io()->success("Deleted {$deleted} row(s) from search_api_item for {$index_id}/{$datasource}.");

    // Optionally reset id maps before re-importing.
    if ($reset_idmap) {
      $this->destroyIdMap($initial);
      if (!empty($update)) {
        $this->destroyIdMap($update);
      }
    }

    // Optionally reset migration status before running.
    if ($reset_status) {
      $this->resetStatus($initial);
      if (!empty($update)) {
        $this->resetStatus($update);
      }
    }

    // Run initial migration.
    $this->runMigration($initial, $simulate, $feedback_every);
    // Run update migration.
    $this->runMigration($update, $simulate, $feedback_every);
  }

  /**
   * Delete Solr docs for a datasource, mark pending, and re-index only
   * that datasource.
   *
   * Arguments:
   *  index_id: Search API index id (matches search_api_item.index_id)
   *  datasource: Datasource id (matches search_api_item.datasource)
   *
   * Options:
   *  --limit: Max number of items to index (0 = all). Default: 0
   *  --batch-size: Items per batch. Default: derive from the index option
   *    'cron_limit' (fallback 50)
   *  --dry-run: If set, simulate the operations without making changes
   *  --no-confirm: If set, skip the confirmation prompt
   *  --sleep: Milliseconds to sleep between batches (throttle). Default: 0
   *  --no-reset: If set, do not delete Solr docs and do not reset
   *    search_api_item.status to 1; only index rows with status = 1
   *
   * Example:
   *  drush usda-aris:index-datasource aris_public_data aris:aris_reports
   *  --limit=0
   *
   * @command usda-aris:index-datasource
   * @aliases uarsa:index-ds
   * @usage drush usda-aris:index-datasource <index_id> <datasource>
   */
  public function indexDatasource(string $index_id, string $datasource, array $options = [
    'limit' => 0,
    'batch-size' => NULL,
    'dry-run' => FALSE,
    'no-confirm' => FALSE,
    'sleep' => 0,
    'no-reset' => FALSE,
  ]) : int {
    $start = microtime(TRUE);

    // Load Search API index.
    /** @var \Drupal\search_api\Entity\Index|null $index */
    $index = SearchApiIndex::load($index_id);
    if (!$index) {
      $this->io()->error("Search API index not found: {$index_id}");
      return 1;
    }

    // Ensure datasource exists on this index (do not restrict to a fixed set).
    $datasource_plugin = $index->getDatasource($datasource);
    if (!$datasource_plugin) {
      $this->io()->error("Datasource '{$datasource}' is not configured on index '{$index_id}'.");
      return 1;
    }

    // Ensure backend is Solr.
    $server = $index->getServerInstance();
    if (!$server) {
      $this->io()->error("Index '{$index_id}' is not assigned to a Search API server.");
      return 1;
    }
    $backend = $server->getBackend();
    if (!$backend instanceof SearchApiSolrBackend) {
      $this->io()->error('This command requires a Solr backend.');
      return 1;
    }

    // Resolve options.
    $limit = (int) ($options['limit'] ?? 0);
    $opt_batch = $options['batch-size'] ?? NULL;
    $sleep_ms = (int) ($options['sleep'] ?? 0);
    $dry_run = (bool) ($options['dry-run'] ?? FALSE);
    $no_confirm = (bool) ($options['no-confirm'] ?? FALSE);
    $no_reset = (bool) ($options['no-reset'] ?? FALSE);

    // Derive batch size from index option 'cron_limit' if not passed.
    $cron_limit = (int) ($index->getOption('cron_limit') ?? 0);
    $batch_size = (int) ($opt_batch !== NULL ? $opt_batch : ($cron_limit > 0 ? $cron_limit : 50));
    if ($batch_size < 1) {
      $batch_size = 50;
    }

    // Preview counts.
    $connection = \Drupal::database();
    $count = (int) $connection->select('search_api_item', 's')
      ->condition('index_id', $index_id)
      ->condition('datasource', $datasource)
      ->countQuery()
      ->execute()
      ->fetchField();

    // Count pending items (status = 1). This is used for the percent
    // calculation and to support --no-reset, where we only index
    // rows with status = 1.
    $pending_count = (int) $connection->select('search_api_item', 's')
      ->condition('index_id', $index_id)
      ->condition('datasource', $datasource)
      ->condition('status', 1)
      ->countQuery()
      ->execute()
      ->fetchField();

    $delete_query = sprintf(
      'search_api_index:"%s" AND search_api_datasource:"%s"',
      $index_id,
      $datasource
    );

    $this->io()->writeln("Index: <info>{$index_id}</info>");
    $this->io()->writeln("Datasource: <info>{$datasource}</info>");
    $this->io()->writeln("Items in DB (search_api_item) for this datasource: <info>{$count}</info>");
    $this->io()->writeln("Batch size: <info>{$batch_size}</info> (cron_limit derived unless overridden)");
    if ($limit > 0) {
      $this->io()->writeln("Limit: <info>{$limit}</info>");
    }
    $this->io()->writeln('Commit cadence: <info>backend/UI defaults</info>');
    if ($no_reset) {
      $this->io()->writeln(
        '<comment>--no-reset:</comment> Will skip Solr delete and DB ' .
        'status reset; will index only rows with status = 1.'
      );
    }
    else {
      // Informational note: actual deletion is performed via the backend's
      // deleteAllIndexItems(), which builds a safe query including index and
      // site hash. The following string is illustrative only.
      $this->io()->writeln(
        "Solr delete (illustrative query): <comment>{$delete_query}</comment>"
      );
    }

    if (!$no_confirm) {
      $confirm_msg = $no_reset
        ? 'Proceed with indexing rows having status = 1 (no Solr delete, ' .
          'no DB status reset)?'
        : 'Proceed with delete in Solr, DB status reset, and re-indexing ' .
          'for this datasource?';
      if (!$this->io()->confirm($confirm_msg)) {
        $this->io()->warning('Aborted by user.');
        return 1;
      }
    }

    // If --no-reset is used and there are no pending rows (status = 1),
    // then all items have already been indexed. Emit a clear message and
    // exit early without running Solr or DB steps.
    if ($no_reset && $pending_count === 0) {
      $prefix = $dry_run ? '[DRY-RUN] ' : '';
      $this->io()->success(
        $prefix . "Index '{$index_id}', datasource '{$datasource}': " .
        'all items already indexed; nothing to do.'
      );
      return 0;
    }

    // Step A: Optionally delete Solr docs for this datasource via backend.
    if ($no_reset) {
      $this->io()->writeln('[SKIP] --no-reset: Skipping Solr delete.');
    }
    else {
      if ($dry_run) {
        $this->io()->writeln('[DRY-RUN] Skipping Solr delete-by-query.');
      }
      else {
        try {
          // Use the backend API which handles index_id + site hash.
          $backend->deleteAllIndexItems($index, $datasource);
          $this->io()->success(
            'Solr documents deleted for the specified datasource.'
          );
        }
        catch (\Throwable $e) {
          $this->io()->error('Solr delete failed: ' . $e->getMessage());
          return 1;
        }
      }
    }

    // Step B: Optionally set status = 1 for all rows in this datasource.
    if ($no_reset) {
      $this->io()->writeln('[SKIP] --no-reset: Skipping DB status reset.');
    }
    else {
      if ($dry_run) {
        $this->io()->writeln(
          '[DRY-RUN] Skipping DB UPDATE of search_api_item.status.'
        );
      }
      else {
        try {
          $connection->update('search_api_item')
            ->fields(['status' => 1])
            ->condition('index_id', $index_id)
            ->condition('datasource', $datasource)
            ->execute();
          $this->io()->success(
            'search_api_item.status set to 1 for the specified datasource.'
          );
        }
        catch (\Throwable $e) {
          $this->io()->error('DB update failed: ' . $e->getMessage());
          return 1;
        }
      }
    }

    // Step C: Index rows with status = 1. With reset disabled, only
    // pending rows are indexed; otherwise we reset statuses first so
    // this still selects all.
    $total_indexed = 0; // Items indexed in this run.
    // Baseline for percent reporting:
    // - With --no-reset, start from items already indexed before this run.
    // - Without --no-reset, start from 0 so percent begins at 0%.
    $already_indexed_before = $no_reset
      ? max($count - $pending_count, 0)
      : 0;
    $total_indexed_overall = $already_indexed_before;
    if ($dry_run) {
      $this->io()->writeln('[DRY-RUN] Skipping indexing.');
    } else {
      try {
        $query = $connection->select('search_api_item', 's')
          ->fields('s', ['item_id'])
          ->condition('index_id', $index_id)
          ->condition('datasource', $datasource)
          ->condition('status', 1)
          ->orderBy('item_id', 'ASC');
        if ($limit > 0) {
          $query->range(0, $limit);
        }
        $result = $query->execute();

        $batch = [];

        foreach ($result as $record) {
          $batch[] = $record->item_id;
          if (count($batch) >= $batch_size) {
            $this->processIndexBatch(
              $index,
              $batch,
              $total_indexed,
              $total_indexed_overall,
              $count
            );
            $batch = [];
            if ($sleep_ms > 0) {
              usleep($sleep_ms * 1000);
            }
          }
        }
        if (!empty($batch)) {
          $this->processIndexBatch(
            $index,
            $batch,
            $total_indexed,
            $total_indexed_overall,
            $count
          );
        }
      }
      catch (\Throwable $e) {
        $this->io()->error('Indexing failed: ' . $e->getMessage());
        return 1;
      }
    }

    // Format elapsed time. Round to whole seconds. If 60s or more, print
    // hh:mm:ss. For shorter runs, print seconds with an 's' suffix.
    $elapsed_seconds = (int) round(microtime(TRUE) - $start);
    if ($elapsed_seconds >= 60) {
      $hours = (int) floor($elapsed_seconds / 3600);
      $minutes = (int) floor(($elapsed_seconds % 3600) / 60);
      $seconds = $elapsed_seconds % 60;
      $elapsed_str = sprintf('%02d:%02d:%02d', $hours, $minutes, $seconds);
      $elapsed_suffix = '';
    }
    else {
      $elapsed_str = (string) $elapsed_seconds;
      $elapsed_suffix = 's';
    }
    $this->io()->success(
      "Index '{$index_id}', datasource '{$datasource}': indexed " .
      "{$total_indexed} item(s) in {$elapsed_str}{$elapsed_suffix}."
    );

    return 0;
  }

  /**
   * Index a batch of item IDs and print concise progress output.
   *
   * The message omits batch numbers and includes cumulative items and
   * percent of total (based on all rows for this datasource). The
   * overall counter includes items that were already indexed before
   * this run when --no-reset is used.
   */
  protected function processIndexBatch(
    IndexInterface $index,
    array $batch,
    int &$total_indexed,
    int &$total_indexed_overall,
    int $total_count
  ) : void {
    if (empty($batch)) {
      return;
    }
    $objects = $index->loadItemsMultiple($batch);
    if (empty($objects)) {
      return;
    }
    $indexed_ids = $index->indexSpecificItems($objects);
    $indexed_in_batch = is_array($indexed_ids) ? count($indexed_ids) : 0;
    $total_indexed += $indexed_in_batch;
    $total_indexed_overall += $indexed_in_batch;
    $pct = 0;
    if ($total_count > 0) {
      $pct = (int) floor(($total_indexed_overall * 100) / $total_count);
    }
    $this->io()->writeln(
      "Indexed {$indexed_in_batch} item(s); cumulative {$total_indexed}; " .
      "{$pct}% of total indexed"
    );
  }

  /**
   * Run a migration by ID using migrate_tools executable for better logging.
   */
  protected function runMigration(string $migration_id, bool $simulate = FALSE, int $feedback_every = 50) : void {
    /** @var \Drupal\migrate_plus\Entity\Migration|null $migration_entity */
    $migration_entity = Migration::load($migration_id);
    if (!$migration_entity) {
      $this->io()->error("Migration not found: {$migration_id}");
      return;
    }

    $this->io()->writeln(($simulate ? '[SIMULATE] ' : '') . "Running migration: {$migration_id}");
    // Use a CLI-aware message to mirror drush mim feedback.
    $message = new DrushEchoMigrateMessage($this->io());
    // Create the runnable plugin instance (implements MigrationInterface).
    /** @var \Drupal\migrate\Plugin\MigrationPluginManagerInterface $manager */
    $manager = \Drupal::service('plugin.manager.migration');
    $migration_plugin = $manager->createInstance($migration_id);
    if (!$migration_plugin) {
      $this->io()->error("Unable to create migration plugin instance: {$migration_id}");
      return;
    }
    // Provide the keyvalue factory and time service required by migrate_tools' executable.
    /** @var \Drupal\Core\KeyValueStore\KeyValueFactoryInterface $kv */
    $kv = \Drupal::service('keyvalue');
    /** @var \Drupal\Component\Datetime\TimeInterface $time */
    $time = \Drupal::service('datetime.time');
    /** @var TranslationInterface $translation */
    $translation = \Drupal::service('string_translation');
    // Signature: (migration, message, keyvalue, time, translation, options[])
    // Add 'feedback' to mirror drush mim progress output every N rows.
    $options = [
      'simulate' => $simulate,
      'feedback' => $feedback_every,
    ];
    $executable = new MigrateExecutable($migration_plugin, $message, $kv, $time, $translation, $options);

    try {
      $result = $executable->import();
      if ($result) {
        $this->io()->success(($simulate ? '[SIMULATE] ' : '') . "Migration completed: {$migration_id}");
        // Emit a final progress line similar to drush mim.
        try {
          if (method_exists($executable, 'getProcessedCount')) {
            $processed = $executable->getProcessedCount();
            $this->io()->writeln("Processed {$processed} item(s) - done with '{$migration_id}'");
          }
        }
        catch (\Throwable $e) {
          // Ignore; progress already shown via message handler when possible.
        }
      }
      else {
        $this->io()->warning(("Migration returned non-success status: {$migration_id}"));
      }
    }
    catch (\Exception $e) {
      $this->io()->error("Migration failed ({$migration_id}): " . $e->getMessage());
    }
  }

  /**
   * Destroy the id map for a migration so it will be recreated on next import.
   */
  protected function destroyIdMap(string $migration_id) : void {
    try {
      /** @var \Drupal\migrate\Plugin\MigrationPluginManagerInterface $manager */
      $manager = \Drupal::service('plugin.manager.migration');
      $instance = $manager->createInstance($migration_id);
      if (!$instance) {
        $this->io()->warning("Cannot reset id map: migration instance not found for {$migration_id}");
        return;
      }
      $instance->getIdMap()->destroy();
      $this->io()->success("Destroyed id map for migration {$migration_id}.");
    }
    catch (\Throwable $e) {
      $this->io()->warning("Failed to destroy id map for {$migration_id}: " . $e->getMessage());
    }
  }

  /**
   * Reset migration status to IDLE (clears busy states before running).
   */
  protected function resetStatus(string $migration_id) : void {
    try {
      /** @var \Drupal\migrate\Plugin\MigrationPluginManagerInterface $manager */
      $manager = \Drupal::service('plugin.manager.migration');
      $instance = $manager->createInstance($migration_id);
      if (!$instance) {
        $this->io()->warning("Cannot reset status: migration instance not found for {$migration_id}");
        return;
      }
      $instance->setStatus(CoreMigrationInterface::STATUS_IDLE);
      $this->io()->success("Reset status to IDLE for migration {$migration_id}.");
    }
    catch (\Throwable $e) {
      $this->io()->warning("Failed to reset status for {$migration_id}: " . $e->getMessage());
    }
  }
}
