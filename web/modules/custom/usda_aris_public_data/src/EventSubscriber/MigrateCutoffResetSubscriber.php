<?php

namespace Drupal\usda_aris_public_data\EventSubscriber;

use Drupal\Core\State\StateInterface;
use Drupal\migrate\Event\MigrateEvents;
use Drupal\migrate\Event\MigrateImportEvent;
use Drupal\migrate\Event\MigrateRollbackEvent;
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
      MigrateEvents::POST_IMPORT => 'onPostImport',
      MigrateEvents::POST_ROLLBACK => 'onPostRollback',
    ];
  }

  /**
   * React to migration completion: clear fixed cutoff state.
   */
  public function onPostImport(MigrateImportEvent $event) : void {
    $this->clearCutoff($event->getMigration()->id());
  }

  /**
   * React to migration rollback completion: clear fixed cutoff state.
   */
  public function onPostRollback(MigrateRollbackEvent $event) : void {
    $this->clearCutoff($event->getMigration()->id());
  }

  /**
   * Delete the state key for the cutoff for a migration id.
   */
  protected function clearCutoff(string $migration_id) : void {
    $key = "usda_aris_public_data.cutoff.$migration_id";
    try {
      \Drupal::state()->delete($key);
      \Drupal::logger('usda_aris_public_data')->notice('Cleared fixed cutoff for @id', ['@id' => $migration_id]);
    }
    catch (\Exception $e) {
      \Drupal::logger('usda_aris_public_data')->error('Failed to clear fixed cutoff for @id: @msg', ['@id' => $migration_id, '@msg' => $e->getMessage()]);
    }
  }
}
