<?php

namespace Drupal\usda_ars_groups\Plugin\Block;

use Drupal\Core\Block\Annotation\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Link;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Url;
use Drupal\group\Entity\GroupInterface;
use Drupal\usda_ars_groups\ArsGroupBlockTrait;
use Drupal\views\Element\View;
use Drupal\views\Views;
use Drupal\Core\Session\AccountInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides 'USDA ARS Location Collaborations' block.
 *
 * @Block(
 *   id = "usda_ars_location_collaborations_block",
 *   admin_label = @Translation("USDA ARS Location Collaborations Block"),
 *   category = @Translation("USDA ARS Blocks")
 * )
 */
class ArsLocationCollaborationsBlock extends BlockBase implements ContainerFactoryPluginInterface {

  use ArsGroupBlockTrait;

  /**
   * The renderer service.
   *
   * @var \Drupal\Core\Render\RendererInterface
   */
  protected RendererInterface $renderer;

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
  public function __construct(array $configuration, $plugin_id, $plugin_definition, RendererInterface $renderer) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);

    $this->renderer = $renderer;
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
      $plugin_definition,
      $container->get('renderer')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function build() {

    if (empty($this->group)) {
      return [];
    }

    $build = [];
    $group_modecode = $this->group->field_modecode->value;
    if (!empty($group_modecode)) {
      $group_modecode = explode('-', $group_modecode);
      $modecode_root = '';
      foreach ($group_modecode as $part) {
        if ($part != '00') {
          $modecode_root .= $part;
        }
      }
      $view = Views::getView('aris_solr_data');
      $view->setArguments([$modecode_root]);
      $view_build = $view->buildRenderable('location_collabs_embed');
      $list = View::preRenderViewElement($view_build);

      if (!empty($list)) {

        $build['wrapper'] = [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#prefix' => "<div id='location-$this->groupId-collabs-block-container' class='location-collabs-block-container'>",
          '#suffix' => '</div>',
          '#attributes' => [
            'class' => [
              'location-collabs-block-container-row',
            ],
          ],
          '#cache' => [
            'max-age' => 0,
          ],
        ];

        $build['wrapper']['collabs_list'] = $list;

      }
      return $build;
    }
    return [];
  }

}
