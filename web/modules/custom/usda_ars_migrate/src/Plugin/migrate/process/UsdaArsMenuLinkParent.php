<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\process;

use Drupal\migrate\Annotation\MigrateProcessPlugin;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;
use Drupal\menu_link_content\Entity\MenuLinkContent;

/**
 * Converts parent numeric ID to menu_link_content:UUID.
 *
 * @MigrateProcessPlugin(
 *   id = "usda_ars_menu_link_parent",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsMenuLinkParent extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {
    if (empty($value)) {
      return NULL;
    }

    $entity = MenuLinkContent::load($value);
    if ($entity) {
      return 'menu_link_content:' . $entity->uuid();
    }

    return NULL;
  }

}
