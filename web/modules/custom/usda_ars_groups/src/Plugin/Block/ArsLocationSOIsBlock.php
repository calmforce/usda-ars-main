<?php

namespace Drupal\usda_ars_groups\Plugin\Block;

use Drupal\Core\Block\Annotation\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\facets\FacetManager\DefaultFacetManager;
use Drupal\usda_ars_groups\ArsGroupBlockTrait;
use Drupal\views\Element\View;
use Drupal\views\Views;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides 'USDA ARS Location SOIs' block.
 *
 * @Block(
 *   id = "usda_ars_location_sois_block",
 *   admin_label = @Translation("USDA ARS Location SOIs Block"),
 *   category = @Translation("USDA ARS Blocks")
 * )
 */
class ArsLocationSOIsBlock extends BlockBase implements ContainerFactoryPluginInterface {

  use ArsGroupBlockTrait;

  /**
   * The facet manager.
   *
   * @var \Drupal\facets\FacetManager\DefaultFacetManager
   */
  protected $facetManager;

  /**
   * The entity storage used for facets.
   *
   * @var \Drupal\Core\Entity\EntityStorageInterface
   */
  protected $facetStorage;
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
  public function __construct(array $configuration, $plugin_id, $plugin_definition, DefaultFacetManager $facet_manager, EntityStorageInterface $facet_storage) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->facetManager = $facet_manager;
    $this->facetStorage = $facet_storage;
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
      $container->get('facets.manager'),
      $container->get('entity_type.manager')->getStorage('facets_facet')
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

      $group_id = $this->group->id();
      $view = Views::getView('aris_solr_data');
      $view->setItemsPerPage(0);
      $view->get_total_rows = TRUE;
      $view->setArguments([$group_modecode]);
      $view_build = $view->buildRenderable('location_sois_block');
      $list = View::preRenderViewElement($view_build);

      /* Here is the entire view as a list of Projects and their SOIs,
       if we ever need it for debugging.
      usage: $build['wrapper']['projects_list'] = $list;
      */
      /** @var \Drupal\facets\FacetInterface $facet */
      $facet = $this->facetStorage->load('sois_facet');
      $facet_build = $this->facetManager->build($facet);

      if (!empty($facet_build[0]['prj_soi_labels'])) {

        $build['wrapper'] = [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#prefix' => "<div id='location-$group_id-sois-block-container' class='grid-container location-sois-block-container'>",
          '#suffix' => '</div>',
          '#attributes' => [
            'class' => [
              'location-sois-block-container-row',
              'grid-row',
            ],
          ],
          '#cache' => [
            'max-age' => 0,
          ],
        ];
        $group_title = $this->group->label();
        $build['wrapper']['location_sois_title'] = [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#value' => 'At the ' . $group_title . ', our research focuses on:',
          '#attributes' => [
            'class' => [
              'location-sois-title',
              'desktop:grid-col-5',
              'tablet:grid-col-5',
              'grid-col-12',
            ],
          ],
        ];
        $facet_results = $facet_build[0]['prj_soi_labels'];
        $soi_items = [];
        foreach ($facet_results as $facet_result) {
          $value = $facet_result['raw_value'];//->getRawValue();
          //$count = $facet_result->getCount();
          $soi_items[] = [
            'body_text' => [
              '#type' => 'html_tag',
              '#tag' => 'span',
              '#value' => $value,
            ],
          ];
        }
        $build['wrapper']['soi_items'] = [
          '#theme' => 'item_list',
          '#items' => $soi_items,
          '#prefix' => "<div class='location-sois-items-list desktop:grid-col-7 tablet:grid-col-7 grid-col-12'>",
          '#suffix' => '</div>',
          '#attributes' => [
            'class' => [
              'location-sois-list',
            ],
          ],
        ];
      }
      return $build;
    }
    return [];
  }

}
