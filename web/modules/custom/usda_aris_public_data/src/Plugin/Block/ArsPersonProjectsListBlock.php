<?php

namespace Drupal\usda_aris_public_data\Plugin\Block;

use Drupal\Core\Block\Annotation\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\views\Element\View;
use Drupal\views\Views;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides 'USDA ARS Location Projects' block.
 *
 * @Block(
 *   id = "usda_ars_person_projects_list_block",
 *   admin_label = @Translation("USDA ARS Person Projects List Block"),
 *   category = @Translation("USDA ARS Blocks")
 * )
 */
class ArsPersonProjectsListBlock extends BlockBase implements ContainerFactoryPluginInterface {

  /**
   * The renderer service.
   *
   * @var \Drupal\Core\Render\RendererInterface
   */
  protected RendererInterface $renderer;
  /**
   * The Person ID.
   *
   * @var int
   */
  protected int $personId = 0;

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
    // Get Group ID from path.
    $route_match = \Drupal::routeMatch();
    $route_name = $route_match->getRouteName();
    if ($route_name == 'entity.node.canonical') {
      $node = $route_match->getParameter('node');
      if ($node->bundle() == 'person') {
        $person_id = $node->field_aris_person_id->value;
        if (!empty($person_id)) {
          $this->personId = (int) $person_id;
        }
      }
    }
    else {
      // Get Person ID from path.
      $path = \Drupal::request()->getPathInfo();
      if ($path_parts = explode('/', $path)) {
        if ($path_parts[1] == 'people-locations' && $path_parts[2] == 'person' && is_numeric($path_parts[3])) {
          $this->personId = (int) $path_parts[3];
        }
      }
    }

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

    if (empty($this->personId)) {
      return [];
    }

    $build = [];

    $view = Views::getView('aris_solr_data');
    $view->setArguments([$this->personId]);
    $view_build = $view->buildRenderable('person_projects_team');
    $person_projects_list = View::preRenderViewElement($view_build);

    if (!empty($view->result)) {

      $build['wrapper'] = [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#prefix' => "<div id='person-$this->personId-projects-block-container' class='person-projects-block-container'>",
        '#suffix' => '</div>',
        '#attributes' => [
          'class' => [
            'person-projects-block-container-row',
            'grid-row',
          ],
        ],
        '#cache' => [
          'max-age' => 0,
        ],
      ];

      $build['wrapper']['projects_list'] = $person_projects_list;

    }
    return $build;
  }

}
