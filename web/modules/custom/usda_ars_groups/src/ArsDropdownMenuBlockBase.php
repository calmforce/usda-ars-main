<?php

namespace Drupal\usda_ars_groups;

use Drupal\Core\Block\BlockBase;
use Drupal\Core\Url;

/**
 * Defines a base block implementation that ARS Menu blocks plugins will extend.
 */
abstract class ArsDropdownMenuBlockBase extends BlockBase {

  /**
   * Builds block render array.
   *
   * @param array $menu_items
   *   The Menu items.
   * @param string $block_id
   *   The Block ID.
   *
   * @return array
   *   The render array.
   */
  public function buildBlockRenderArray(array $menu_items, string $block_id): array {

    $links = [];
    foreach ($menu_items as $link_path => $link_title) {
      $link[$link_path] = [
        'title' => $link_title,
        'url' => Url::fromUri('internal:' . $this->group_path . '/' . $link_path),
      ];
      $links += $link;
    }

    $build["menu-$block_id"] = [
      '#type' => 'container',
      '#prefix' => "<div id='location-$this->groupId-$block_id-block-container' class='location-menu $block_id'>",
      '#suffix' => '</div>',
      '#attributes' => [
        'class' => [
          "location-$block_id-menu",
          "$block_id-block-container",
        ],
      ],
      '#cache' => [
        'max-age' => 0,
      ],
      '#create_placeholder' => FALSE,
    ];
    $build["menu-$block_id"]['links'] = [
      '#type' => 'dropbutton',
      '#dropbutton_type' => 'small',
      '#links' => $links,
      '#attributes' => [
        'class' => [
          'group-menu-links',
          "$block_id-links",
          'desktop:grid-col-2', 'tablet:grid-col-2', 'grid-col-12',
        ],
      ],
    ];
    return $build;
  }

}
