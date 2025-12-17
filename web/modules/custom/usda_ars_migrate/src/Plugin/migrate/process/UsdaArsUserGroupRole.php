<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\process;

use Drupal\migrate\Annotation\MigrateProcessPlugin;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Process plugin for User Group Role.
 *
 * @MigrateProcessPlugin(
 *   id = "user_group_role",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsUserGroupRole extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {
    if (!is_array($value)) {
      return NULL;
    }
    $group_type = $value[0];
    $user_role = $value[1];
    switch ($user_role) {
      case 'admin':
        return 'admin';
      case 'content_editor':
        switch ($group_type) {
          case 'headquarters':
          case 'resrch_unit':
          case 'nat_prog_grp':
            return 'grp_content_editor';
          case 'hq_office':
          case 'area':
          case 'city':
            return 'group_content_editor';
          case 'rsch_center':
            return 'grp_content_edit';
          case 'nat_progrm':
            return 'grp_cont_editor';
        }
    }

    return NULL;
  }

}
