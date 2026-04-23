<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\process;

use Drupal\migrate\Annotation\MigrateProcessPlugin;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Process plugin for Group Relationship Type Lookup.
 *
 * @MigrateProcessPlugin(
 *   id = "usda_relationship_type_lookup",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsGroupRelationshipTypeLookup extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {
    $type_map = [
      'headquarters-group_media-software' => 'headquarters-251757905d8d7facef4',
      'hq_office-group_node-news_article' => 'hq_office-381af3376544abe62a3949',
      'hq_ofc_div-group_node-news_article' => 'hq_ofc_div-381af3376544abe62a394',
      'rsch_center-group_content_menu:research_group_menu' => 'rsch_center-76edfe13414ffea4703b',
      'resrch_unit-group_content_menu:research_group_menu' => 'resrch_unit-76edfe13414ffea4703b',
      'area-group_content_menu:research_group_menu' => 'area-76edfe13414ffea4703b3b8544c',
    ];
    if (!empty($type_map[$value])) {
      return $type_map[$value];
    }
    return $value;
  }

}
