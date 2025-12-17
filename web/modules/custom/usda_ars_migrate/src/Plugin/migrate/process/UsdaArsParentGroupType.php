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
 *   id = "usda_ars_parent_group_type",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsParentGroupType extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {
    $type_map = [
      'Homepage' => 'headquarters',
      'NationalProgramMain' => 'hq_office',
      'NationalProgramGroup' => 'nat_prog_grp',
      'NationalProgram' => 'nat_progrm',
      'ARSLocations' => 'ars_locations',
      'Area' => 'area',
      'City' => 'city',
    ];
    if (!empty($type_map[$value])) {
      return $type_map[$value];
    }
    $parent_level =  $row->getSourceProperty('parent_level');
    if ($value == 'ResearchUnit') {
      // Parent Level == 4 Parent == Research Center.
      return $parent_level == 4 ? 'rsch_center' : 'resrch_unit';
    }
    elseif ($value == 'Subsite') {
      return $parent_level == 3 ? 'hq_ofc_div' : 'hq_office';
    }
    return NULL;
  }

}
