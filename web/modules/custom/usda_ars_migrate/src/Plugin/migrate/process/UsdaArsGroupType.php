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
 *   id = "usda_ars_group_type",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsGroupType extends ProcessPluginBase {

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
    $level =  $row->getSourceProperty('level');
    if ($value == 'ResearchUnit') {
      // Level == 4 Parent == City, Level == 5 Parent == Research Center.
      return $level == 4 ? 'rsch_center' : 'resrch_unit';
    }
    elseif ($value == 'Subsite') {
      return $level == 3 ? 'hq_ofc_div' : 'hq_office';
    }
    return NULL;
  }

}
