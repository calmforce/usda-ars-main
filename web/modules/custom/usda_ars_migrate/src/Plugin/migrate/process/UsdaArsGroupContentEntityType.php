<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\process;

use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Process plugin for group content entity type,
 * either group_node or group_media.
 *
 * @MigrateProcessPlugin(
 *   id = "usda_ars_group_content_entity_type",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsGroupContentEntityType extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {

    return $value == 'SoftwareItem' ? 'group_media' : 'group_node';
  }

}
