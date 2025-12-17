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
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides 'USDA ARS Location Projects' block.
 *
 * @Block(
 *   id = "usda_ars_location_projects_list_block",
 *   admin_label = @Translation("USDA ARS Location Projects List Block"),
 *   category = @Translation("USDA ARS Blocks")
 * )
 */
class ArsLocationProjectsListBlock extends BlockBase implements ContainerFactoryPluginInterface {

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
      $view->setItemsPerPage(0);
      $view->get_total_rows = TRUE;
      $view->setArguments([$modecode_root]);
      $view_build = $view->buildRenderable('location_projects_block');
      $list = View::preRenderViewElement($view_build);

      /* Here is the entire view as a list of Projects and their SOIs,

      usage: $build['wrapper']['projects_list'] = $list;
      */

      if (!empty($list)) {

        $build['wrapper'] = [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#prefix' => "<div id='location-$this->groupId-projects-block-container' class='grid-container location-projects-block-container'>",
          '#suffix' => '</div>',
          '#attributes' => [
            'class' => [
              'location-projects-block-container-row',
              'grid-row',
            ],
          ],
          '#cache' => [
            'max-age' => 0,
          ],
        ];

        $group_title = $this->group->label();
        $search_page_link_url = Url::fromUserInput('/research/projects/' . $modecode_root);
        $search_page_link = Link::fromTextAndUrl('Project Search', $search_page_link_url);
        $search_page_link = $search_page_link->toRenderable();
        $search_page_link['#attributes'] = array('class' => array('bg-green', 'text-white', 'button--primary', 'button--small'));
        $rendered_search_link = $this->renderer->render($search_page_link);
        $build['wrapper']['search_page_link-top'] = [
          '#prefix' => "<div id='location-$this->groupId-projects-search-link-top' class='location-projects-search-link'> ",
          '#suffix' => '</div><div><hr></div>',
          '#markup' => 'Use ' . $rendered_search_link . ' to query all research projects at this location',
        ];
        $build['wrapper']['projects_list'] = $list;
        $group_alias = \Drupal::service('path_alias.manager')->getAliasByPath('/group/' . $this->group->id());
        $url = Url::fromUserInput($group_alias . '/collaborations');
        $project_link = Link::fromTextAndUrl(t(' Collaborations page'), $url);
        $project_link = $project_link->toRenderable();
        // If you need some attributes.
        $project_link['#attributes'] = array('class' => array('button', 'button-action', 'button--primary', 'button--small'));
        $rendered_link = $this->renderer->render($project_link);
        $build['wrapper']['collabs_link'] = [
          '#prefix' => "<div id='location-$this->groupId-projects-collabs-link' class='location-projects-collabs-link'>",
          '#suffix' => '</div><div><hr></div>',
          '#markup' => 'For other collaborative projects and agreements, see the ' . $rendered_link,
        ];
        $build['wrapper']['search_page_link-bottom'] = [
          '#prefix' => "<div id='location-$this->groupId-projects-search-link-bottom' class='location-projects-search-link'>",
          '#suffix' => '</div><div><hr></div>',
          '#markup' => 'Use ' . $rendered_search_link . ' to query all research projects at this location',
        ];

      }
      return $build;
    }
    return [];
  }

}
