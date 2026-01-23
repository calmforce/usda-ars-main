<?php

namespace Drupal\usda_aris_public_data\Commands;

use Drush\Commands\DrushCommands;
use Drupal\migrate_plus\Entity\Migration;
use Drupal\migrate_tools\MigrateExecutable;
use Drupal\migrate_tools\MigrateMessage;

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
  ]) : void {
    $initial = $options['initial'] ?? 'aris_people';
    $update = $options['update'] ?? 'aris_people_update';
    $simulate = (bool) ($options['simulate'] ?? FALSE);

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

    // Run initial migration.
    $this->runMigration($initial, $simulate);
    // Run update migration.
    $this->runMigration($update, $simulate);
  }

  /**
   * Run a migration by ID using migrate_tools executable for better logging.
   */
  protected function runMigration(string $migration_id, bool $simulate = FALSE) : void {
    /** @var \Drupal\migrate_plus\Entity\Migration|null $migration */
    $migration = Migration::load($migration_id);
    if (!$migration) {
      $this->io()->error("Migration not found: {$migration_id}");
      return;
    }

    $this->io()->writeln(($simulate ? '[SIMULATE] ' : '') . "Running migration: {$migration_id}");
    $message = new MigrateMessage();
    $executable = new MigrateExecutable($migration, $message, NULL, $simulate);

    try {
      $result = $executable->import();
      if ($result) {
        $this->io()->success(($simulate ? '[SIMULATE] ' : '') . "Migration completed: {$migration_id}");
      }
      else {
        $this->io()->warning(("Migration returned non-success status: {$migration_id}"));
      }
    }
    catch (\Exception $e) {
      $this->io()->error("Migration failed ({$migration_id}): " . $e->getMessage());
    }
  }
}
