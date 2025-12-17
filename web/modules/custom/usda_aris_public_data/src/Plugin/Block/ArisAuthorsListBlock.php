<?php

namespace Drupal\usda_aris_public_data\Plugin\Block;

use Drupal\Core\Block\Annotation\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
//use Drupal\usda_aris_public_data\ArisAuthorsListBuilder;
use Drupal\views\Element\View;
use Drupal\views\Views;
//use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides 'USDA ARS Publication Authors List' block.
 *
 * @Block(
 *   id = "usda_aris_authors_list_block",
 *   admin_label = @Translation("USDA ARS Publication Authors List"),
 *   category = @Translation("USDA ARS Blocks")
 * )
 */
class ArisAuthorsListBlock extends BlockBase {

  /*
  /**
   * The Aris Authors list builder.
   *
   * @var ArisAuthorsListBuilder
   */
  //protected ArisAuthorsListBuilder $authorsListBuilder;

  /**
   * The region term ID.
   *
   * @var int
   */
  protected int $publicationId = 0;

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
    // Get Publication ID from path.
    $path = \Drupal::request()->getPathInfo();
    $normal_path = \Drupal::service('path_alias.manager')->getPathByAlias($path);
    if ($path_parts = explode('/', $normal_path)) {
      if ($path_parts[1] == 'research' && $path_parts[2] == 'publications' && $path_parts[3] == 'publication' && is_numeric($path_parts[4])) {
        $this->publicationId = (int) $path_parts[4];
      }
    }
  }

  /**
   * {@inheritdoc}
   */
/*  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('usda_aris_public_data.authors_list_builder')
    );
  }*/

  /**
   * {@inheritdoc}
   */
  public function build() {
    $build = [];
    //return $this->publicationId ? $this->authorsListBuilder->buildAuthorsList($this->publicationId) : [];
    if (!empty($this->publicationId)) {
      $view = Views::getView('aris_solr_data');
      $view->setArguments([$this->publicationId]);
      $view_build = $view->buildRenderable('pub_authors_block');
      $list = View::preRenderViewElement($view_build);
      if (!empty($view->result)) {
        $build['wrapper'] = [
          '#type' => 'container',
          '#prefix' => '<div id="publication-authors-container">',
          '#suffix' => '</div>',
          '#attributes' => [
            'class' => [
              'publication-authors-container',
              'container',
            ],
          ],
/*          '#cache' => [
            'max-age' => 0,
          ],*/
        ];
        $build['wrapper']['authors_list'] = $list;
      }
    }
    return $build;
  }

}
