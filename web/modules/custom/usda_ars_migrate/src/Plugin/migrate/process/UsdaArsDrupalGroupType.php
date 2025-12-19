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
 *   id = "usda_ars_drupal_group_type",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsDrupalGroupType extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($group_id, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {

    $storage = \Drupal::entityTypeManager()->getStorage('group');
    $group = $storage->load($group_id);
    return $group?->bundle();
  }

}
