<?php

namespace Drupal\usda_aris_public_data\Commands;

use Drush\Commands\DrushCommands;

/**
 * Drush commands to manage the fixed cutoff state for ARIS update migrations.
 */
class ArisCutoffCommands extends DrushCommands {

  /**
   * Clear fixed cutoff and per-run keys for a migration.
   *
   * @command usda-aris:clear-cutoff
   * @aliases uarsa:clear-cutoff
   *
   * @param string $migration_id
   *   Migration ID (e.g., aris_people_update).
   *
   * @usage drush usda-aris:clear-cutoff aris_people_update
   *   Clears fixed cutoff keys for aris_people_update.
   */
  public function clearCutoff(string $migration_id) : void {
    $keys = [
      "usda_aris_public_data.cutoff.$migration_id",
      "usda_aris_public_data.run_max_highwater.$migration_id",
      "usda_aris_public_data.run_started.$migration_id",
    ];
    $deleted = 0;
    foreach ($keys as $key) {
      try {
        \Drupal::state()->delete($key);
        $deleted++;
      }
      catch (\Exception $e) {
        $this->io()->warning("Failed to delete state key $key: " . $e->getMessage());
      }
    }
    $this->io()->success("Cleared $deleted key(s) for migration $migration_id.");
  }
}
