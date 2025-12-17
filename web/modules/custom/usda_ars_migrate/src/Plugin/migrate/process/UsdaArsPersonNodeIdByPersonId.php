<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\process;

use Drupal\migrate\Annotation\MigrateProcessPlugin;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\MigrateSkipProcessException;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;
use Drupal\node\Entity\Node;

/**
 * Process plugin for Person node ID by Person ID.
 *
 * @MigrateProcessPlugin(
 *   id = "usda_person_node_id_by_person_id",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsPersonNodeIdByPersonId extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   * @throws MigrateSkipProcessException
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {

    $entityTypeManager = \Drupal::getContainer()->get('entity_type.manager');
    $query = $entityTypeManager->getStorage('node')->getQuery();
    $query->condition('field_aris_person_id', $value); // Adjust the condition as needed
    $entity_ids = $query->execute();

    if (!empty($entity_ids)) {
      return $entity_ids[0];
    }

    return NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function multiple() {
    return TRUE;
  }

}
