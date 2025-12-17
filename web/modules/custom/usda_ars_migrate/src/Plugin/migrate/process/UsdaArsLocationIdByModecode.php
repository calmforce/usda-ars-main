<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\process;

use Drupal\migrate\Annotation\MigrateProcessPlugin;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\MigrateSkipProcessException;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;
use Drupal\node\Entity\Node;

/**
 * Process plugin for Location ID by MODECODE.
 *
 * @MigrateProcessPlugin(
 *   id = "usda_location_id_by_modecode",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsLocationIdByModecode extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   * @throws MigrateSkipProcessException
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {

    $entityTypeManager = \Drupal::getContainer()->get('entity_type.manager');
    $query = $entityTypeManager->getStorage('group')->getQuery();
    $query->accessCheck(FALSE);
    $query->condition('field_modecode', $value); // Adjust the condition as needed
    $entity_ids = $query->execute();

    if (!empty($entity_ids)) {
      return array_keys($entity_ids)[0];
    }

    return NULL;
  }

}
