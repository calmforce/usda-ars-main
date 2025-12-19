<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\process;

use Drupal\migrate\Annotation\MigrateProcessPlugin;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Process plugin for Location Node Url Suffix.
 *
 * @MigrateProcessPlugin(
 *   id = "usda_ars_location_node_suffix",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsLocationNodeUrlSuffix extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($node_type, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {

    $node_bundles = [
      'about_us' => 'about-us',
      'careers' => 'careers',
      'collabs' => 'collaborations',
      'news' => 'news',
      'pubs' => 'publications',
      'projects' => 'research-projects',
      'software' => 'software',
      'staff' => 'people',
    ];

    return $node_bundles[$node_type]? : NULL;
  }

}
