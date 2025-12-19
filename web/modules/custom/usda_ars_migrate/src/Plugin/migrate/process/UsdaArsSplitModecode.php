<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\process;

use Drupal\migrate\Annotation\MigrateProcessPlugin;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\MigrateSkipProcessException;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Process plugin to split MODECODE.
 *
 * @MigrateProcessPlugin(
 *   id = "usda_ars_split_modecode",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsSplitModecode extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   * @throws MigrateSkipProcessException*
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {

    if (empty($value)) {
      throw new MigrateSkipProcessException();
    }

    if (strlen($value) == 8) {
      $chunks = str_split($value, 2);
      $value = implode('-', $chunks);
    }
    return $value;
  }

}
