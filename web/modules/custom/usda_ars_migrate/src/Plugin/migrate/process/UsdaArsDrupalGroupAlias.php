<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\process;

use Drupal\migrate\Annotation\MigrateProcessPlugin;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Process plugin for Drupal Group Type.
 *
 * @MigrateProcessPlugin(
 *   id = "usda_ars_group_alias",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsDrupalGroupAlias extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($group_id, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {

    $group_alias = \Drupal::service('path_alias.manager')->getAliasByPath('/group/' . $group_id);
    return $group_alias? : NULL;
  }

}
