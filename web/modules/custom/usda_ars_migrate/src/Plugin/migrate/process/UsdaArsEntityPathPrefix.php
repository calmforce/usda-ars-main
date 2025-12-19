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
 *   id = "usda_ars_entity_path_prefix",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsEntityPathPrefix extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {
    $group_types =  ['ARSLocations', 'Area', 'City', 'ResearchUnit', 'Subsite', 'NationalProgramMain', 'NationalProgramGroup', 'NationalProgram'];
    if (in_array($value, $group_types)) {
      $prefix = '/group/';
    }
    elseif ($value == 'SoftwareItem') {
      $prefix = '/media/';
    }
    else {
      $prefix = '/node/';
    }
    return $prefix;
  }

}
