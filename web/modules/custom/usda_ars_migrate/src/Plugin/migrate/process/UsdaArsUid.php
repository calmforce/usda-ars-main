<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\process;

use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Process plugin for node author ID.
 *
 * @MigrateProcessPlugin(
 *   id = "usda_ars_node_author_id",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsUid extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {

    return empty($value) ? 1: $value;
  }

}
