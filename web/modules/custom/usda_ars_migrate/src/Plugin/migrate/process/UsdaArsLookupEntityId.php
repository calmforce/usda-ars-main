<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\process;

use Drupal\migrate\Annotation\MigrateProcessPlugin;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\MigrateSkipRowException;
use Drupal\migrate\Plugin\migrate\process\MigrationLookup;
use Drupal\migrate\Row;

/**
 * Process plugin for lookup parent folder ID.
 *
 * Parent node could be migrated earlier as Top Level Folder or Subfolder.
 *
 * @MigrateProcessPlugin(
 *   id = "usda_lookup_entity_id"
 * )
 */
class UsdaArsLookupEntityId extends MigrationLookup {

  /**
   * {@inheritdoc}
   *
   * @throws MigrateSkipRowException
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {

    $migrations = [
      'usda_ars_migrate_person_site_children',
      'usda_ars_migrate_content_pages',
      'usda_ars_migrate_news_articles',
      'usda_ars_migrate_person_site_pages',
      'usda_ars_migrate_locations',
      'usda_ars_migrate_top_site_pages',
      'usda_ars_migrate_software',
    ];
    $node_id = NULL;
    foreach ($migrations as $migration) {
      $this->configuration['migration']  = $migration;
      if ($node_id = parent::transform($value, $migrate_executable, $row, $destination_property)) {
        break;
      }
    }
    return $node_id;
  }

}
