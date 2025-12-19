<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\process;

use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Process plugin for node author ID.
 *
 * @MigrateProcessPlugin(
 *   id = "usda_ars_user_role",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsUserRole extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {
    $group_id = $row->getSourceProperty('GroupID');
    if ($group_id != -1) {
      return NULL;
    }
    return $value;
  }

}
