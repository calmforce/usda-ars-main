<?php

namespace Drupal\usda_ars_groups\Plugin\Block;

use Drupal\Core\Block\Annotation\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Link;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\usda_ars_groups\ArsGroupBlockTrait;
use Drupal\views\Element\View;
use Drupal\views\Views;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides 'USDA ARS Location News' block.
 *
 * @Block(
 *   id = "usda_ars_location_news_block",
 *   admin_label = @Translation("USDA ARS Location News Block"),
 *   category = @Translation("USDA ARS Blocks")
 * )
 */
class ArsLocationNewsBlock extends BlockBase implements ContainerFactoryPluginInterface {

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
    if (!empty($this->groupId)) {
      $group_modecode = explode('-', $this->group->field_modecode->value);
      $modecode_root = '';
      foreach ($group_modecode as $part) {
        if ($part != '00') {
          $modecode_root .= $part;
        }
      }
      $view = Views::getView('news_articles_about_location');
      $view->initHandlers();
      $filter_handler = $view->filter['field_places_modecodes_value'];
      if ($filter_handler) { // Make sure the filter exists.
        $filter_handler->value = $modecode_root;
      }
      $view_build = $view->buildRenderable('news_about_location_block');
      $grid = View::preRenderViewElement($view_build);

      if (!empty($view->result)) {
        $build['wrapper'] = [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#prefix' => "<div id='location-$this->groupId-news-block-container' class='location-news-block-container'>",
          '#suffix' => '</div>',
          '#attributes' => [
            'class' => [
              'location-news-block-container-row',
              'grid-row',
            ],
          ],
          '#cache' => [
            'max-age' => 0,
          ],
        ];

        $build['wrapper']['news'] = $grid;

      }
      return $build;
    }
    return [];
  }

}
