<?php

namespace Drupal\usda_aris_public_data\EventSubscriber;

use Drupal\Core\State\StateInterface;
use Drupal\migrate\Event\MigrateEvents;
use Drupal\migrate\Event\MigrateImportEvent;
use Drupal\migrate\Event\MigrateRollbackEvent;
// Note: PRE_IMPORT also uses MigrateImportEvent.
use Drupal\migrate\Event\MigratePostRowSaveEvent;
use Drupal\migrate\Event\MigrateMapDeleteEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Clears fixed cutoff state after migrate import/rollback.
 */
class MigrateCutoffResetSubscriber implements EventSubscriberInterface {

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents() : array {
    return [
      // Clear the fixed cutoff right before an import run starts, so the
      // first query during this run computes and freezes a fresh value.
      MigrateEvents::PRE_IMPORT => 'onPreImport',
      // And clear on rollback completion.
      MigrateEvents::POST_ROLLBACK => 'onPostRollback',
      // Clear after saving the last row (when detected).
      MigrateEvents::POST_ROW_SAVE => 'onPostRowSave',
      // Clear when the migration is Reset (map delete via UI/Drush).
      MigrateEvents::MAP_DELETE => 'onMapDelete',
    ];
  }

  /**
   * React to migration starting: clear fixed cutoff state.
   */
  public function onPreImport(MigrateImportEvent $event) : void {
    $migration_id = $event->getMigration()->id();
    $run_started_key = "usda_aris_public_data.run_started.$migration_id";
    try {
      $already_started = \Drupal::state()->get($run_started_key);
      if ($already_started) {
        // This is another batch within the same run; do not clear.
        return;
      }
      // Mark run as started and clear any stale per-run keys once.
      \Drupal::state()->set($run_started_key, 1);
      $this->clearCutoff($migration_id);
      \Drupal::logger('usda_aris_public_data')->notice('Marked run started for @id and cleared stale cutoff keys.', ['@id' => $migration_id]);
    }
    catch (\Exception $e) {
      \Drupal::logger('usda_aris_public_data')->error('Failed in PRE_IMPORT for @id: @msg', ['@id' => $migration_id, '@msg' => $e->getMessage()]);
    }
  }

  /**
   * React to rollback completion: clear fixed cutoff state.
   */
  public function onPostRollback(MigrateRollbackEvent $event) : void {
    $this->clearCutoff($event->getMigration()->id());
  }

  /**
   * On each row save, check whether this is the last row for the run.
   * If so, clear the fixed cutoff key to avoid stale values.
   */
  public function onPostRowSave(MigratePostRowSaveEvent $event) : void {
    $migration_id = $event->getMigration()->id();
    $row = $event->getRow();
    // State keys.
    $fixed_key = "usda_aris_public_data.cutoff.$migration_id";
    $target_max_key = "usda_aris_public_data.run_max_highwater.$migration_id";
    try {
      $target_highwater = \Drupal::state()->get($target_max_key);
      if ($target_highwater === NULL) {
        return; // Nothing to compare against.
      }
      // Determine the row's highwater property value.
      $row_highwater = NULL;
      foreach (['people_highwater', 'pub_highwater', 'prj_highwater'] as $highwater_property) {
        $property_value = $row->getSourceProperty($highwater_property);
        if ($property_value !== NULL) { $row_highwater = (int) $property_value; break; }
      }
      if ($row_highwater !== NULL && $row_highwater === (int) $target_highwater) {
        // Clear both the fixed cutoff and the cached target max.
        \Drupal::state()->delete($fixed_key);
        \Drupal::state()->delete($target_max_key);
        // Mark run finished so next PRE_IMPORT clears again.
        \Drupal::state()->delete('usda_aris_public_data.run_started.' . $migration_id);
        \Drupal::logger('usda_aris_public_data')->notice('Detected last row for @id (highwater=@highwater); cleared fixed cutoff.', [
          '@id' => $migration_id,
          '@highwater' => (string) $row_highwater,
        ]);
      }
    }
    catch (\Exception $e) {
      \Drupal::logger('usda_aris_public_data')->error('Failed in POST_ROW_SAVE for @id: @msg', ['@id' => $migration_id, '@msg' => $e->getMessage()]);
    }
  }

  /**
   * Delete the state key for the cutoff for a migration id.
   */
  protected function clearCutoff(string $migration_id) : void {
    $key = "usda_aris_public_data.cutoff.$migration_id";
    $max_hw_key = "usda_aris_public_data.run_max_highwater.$migration_id";
    $run_started_key = "usda_aris_public_data.run_started.$migration_id";
    try {
      \Drupal::state()->delete($key);
      \Drupal::state()->delete($max_hw_key);
      \Drupal::state()->delete($run_started_key);
      \Drupal::logger('usda_aris_public_data')->notice('Cleared fixed cutoff for @id', ['@id' => $migration_id]);
    }
    catch (\Exception $e) {
      \Drupal::logger('usda_aris_public_data')->error('Failed to clear fixed cutoff for @id: @msg', ['@id' => $migration_id, '@msg' => $e->getMessage()]);
    }
  }

  /**
   * React to Reset (map delete) operation: clear fixed cutoff and per-run keys.
   */
  public function onMapDelete(MigrateMapDeleteEvent $event) : void {
    $this->clearCutoff($event->getMigration()->id());
  }
}
