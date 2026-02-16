<?php

namespace Drupal\usda_aris_public_data\Commands;

use Drush\Commands\DrushCommands;
use Drupal\migrate_plus\Entity\Migration;
use Drupal\migrate_tools\MigrateExecutable;
use Drupal\migrate\MigrateMessage;
use Drupal\usda_aris_public_data\DrushEchoMigrateMessage;
use Drupal\Core\StringTranslation\TranslationInterface;
use Drupal\migrate\Plugin\MigrationInterface as CoreMigrationInterface;

/**
 * Drush commands for USDA ARIS Public Data utilities.
 */
class UsdaArisPublicDataCommands extends DrushCommands {

  /**
   * Purge Search API items for a given index/datasource and reseed via migrations.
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
   *    specified initial and update migrations before running them (schema will
   *    be recreated automatically on import)
   *  --reset-status: If set, reset the migration status to IDLE before running
   *    (useful if a previous run left the migration in a busy state)
   *  --feedback: Integer. Emit a progress line every N items (default: 50),
   *    similar to drush mim. Lower numbers are noisier.
   *
   * Example:
   *  drush usda-aris:reseed-search-api aris_public_data aris:aris_people --initial=aris_people --update=aris_people_update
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
