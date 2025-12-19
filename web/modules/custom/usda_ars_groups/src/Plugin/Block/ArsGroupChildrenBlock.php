<?php

namespace Drupal\usda_ars_groups\Plugin\Block;

use Drupal\Core\Block\Annotation\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\usda_ars_groups\ArsGroupBlockTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides 'USDA ARS Group Children' block.
 *
 * @Block(
 *   id = "usda_ars_group_children_block",
 *   admin_label = @Translation("USDA ARS Group Children Block"),
 *   category = @Translation("USDA ARS Blocks")
 * )
 */
class ArsGroupChildrenBlock extends BlockBase implements ContainerFactoryPluginInterface {

  use ArsGroupBlockTrait;
  /**
   * {@inheritdoc}
   *
   * @param array $configuration
   *   The configuration array.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin definition.
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    // Calling ArsGroupBlockTrait function.
    $this->setGroupFromRoute();
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition
    );
  }

  /**
   * {@inheritdoc}
   */
  public function build() {
    if (!empty($this->group)) {
      /** @var \Drupal\subgroup\Entity\SubgroupHandlerInterface $handler */
      $handler = \Drupal::entityTypeManager()->getHandler('group', 'subgroup');
      try {
        $children = $handler->getChildren($this->group);
      }
      catch(\Exception $exception) {
        return [];
      }
      if (empty($children)) {
        return [];
      }

      if ($this->group->bundle() == 'area') {
        $title = $this->group->label() . ' Cities';
      }
      else {
        $title = 'Research Units';
      }

      $build['wrapper'] = [
        '#type' => 'container',
        '#prefix' => "<div id='location-$this->groupId-children-block-container'>",
        '#suffix' => '</div>',
        '#attributes' => [
          'class' => [
            'location-children-block-container',
            'container',
          ],
        ],
        '#cache' => [
          'max-age' => 0,
        ],
      ];
      $build['wrapper']['title'] = [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => $title,
        '#attributes' => [
          'class' => [
            'location-children-block-title',
          ],
        ],
      ];
      foreach ($children as $child_group) {
        $group_id = $child_group->id();
        $build['wrapper']['child'][$group_id] = [
          '#prefix' => "<div id='child-group-$group_id' class='child-group-link'>",
          '#suffix' => '</div>',
          '#type' => 'link',
          '#url' => $child_group->toUrl(),
          '#title' => $child_group->label(),
          '#options' => [
            'attributes' => [
              'class' => 'child-group-link',
              'target' => '_blank'
            ]
          ],
        ];
      }

      return $build;
    }
    return [];
  }

}
