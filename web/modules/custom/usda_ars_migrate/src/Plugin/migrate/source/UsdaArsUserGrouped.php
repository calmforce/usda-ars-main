<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\source;

use Drupal\migrate\Annotation\MigrateSource;
use Drupal\migrate\Row;

/**
 * Defines UsdaArsUserGrouped source plugin.
 *
 * @MigrateSource(
 *   id = "usda_ars_grouped_user",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsUserGrouped extends User {

  /**
   * {@inheritdoc}
   */
  public function query() {
    $query = parent::query();
    $query->condition('u.startStructureID', -1, '<>');
    return $query;
  }

}
