<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\process;

use Drupal\migrate\Annotation\MigrateProcessPlugin;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Process plugin for Drupal Parent Group Type.
 *
 * @MigrateProcessPlugin(
 *   id = "usda_ars_content_entity_bundle",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsContentEntityBundle extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {

    if (!is_array($value)) {
      return NULL;
    }
    if ($value[1] == 'group_node') {
      $storage = \Drupal::entityTypeManager()->getStorage('node');
    }
    else {
      $storage = \Drupal::entityTypeManager()->getStorage('media');
    }
    $entity = $storage->load($value[0]);
    return $entity?->bundle();
  }

}
