<?php

namespace Drupal\usda_ars_groups\Plugin\Block;

use Drupal\Core\Block\Annotation\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Link;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Url;
use Drupal\usda_ars_groups\ArsGroupBlockTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides 'USDA ARS NP Project Info' block.
 *
 * @Block(
 *   id = "usda_ars_np_project_info_block",
 *   admin_label = @Translation("USDA ARS NP Project Info Block"),
 *   category = @Translation("USDA ARS Blocks")
 * )
 */
class ArsNPProjectInfoBlock extends BlockBase implements ContainerFactoryPluginInterface {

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
   * @param \Drupal\usda_ars_groups\ArsLocationHierarchyProvider $location_hierarchy
   *   The usda_ars_groups location hierarchy provider.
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

    if (empty($this->group) || $this->group->bundle() != 'nat_progrm') {
      return [];
    }

    $np_code = $this->group->field_np_code->value;
    if (empty($np_code)) {
      return [];
    }

    $build['wrapper'] = [
      '#type' => 'container',
      '#prefix' => "<div id='np-$this->groupId-project-info-block-container'>",
      '#suffix' => '</div>',
      '#attributes' => [
        'class' => [
          'np-projects-info-block-container',
          'grid-container',
        ],
      ],
      '#cache' => [
        'max-age' => 0,
      ],
    ];
    $build['wrapper']['grid_row'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => [
        'class' => [
          'np-projects-grid-row',
          'grid-row',
        ],
      ],
    ];

    $url = Url::fromUserInput( '/research/research-programs-by-state/' . $np_code);
    $project_info_link = Link::fromTextAndUrl(t('Projects in this Program by State'), $url);
    $projects_by_state_link = $project_info_link->toRenderable();
    $rendered_link = $this->renderer->render($projects_by_state_link);
    $build['wrapper']['grid_row']['projects_by_state'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#value' => $rendered_link,
      '#attributes' => [
        'class' => [
          'np-projects-by-state',
          'desktop:grid-col-3',
          'tablet:grid-col-6',
          'mobile-lg:grid-col-12',
        ],
        'onclick' => "window.location.href='". $url->toString(). "'",
        'style' => 'cursor:pointer;',
      ],
    ];

    $url = Url::fromUserInput( '/research/project-list-by-program/' . $np_code);
    $project_info_link = Link::fromTextAndUrl(t('Projects in this Program'), $url);
    $np_projects_link = $project_info_link->toRenderable();
    $rendered_link = $this->renderer->render($np_projects_link);
    $build['wrapper']['grid_row']['projects_in_this_program'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#value' => $rendered_link,
      '#attributes' => [
        'class' => [
          'np-projects-in-this-program',
          'desktop:grid-col-3',
          'tablet:grid-col-6',
          'mobile-lg:grid-col-12',
        ],
        'onclick' => "window.location.href='". $url->toString(). "'",
        'style' => 'cursor:pointer;',
      ],
    ];

    $url = Url::fromUserInput( '/research/publications/np-publications/' . $np_code);
    $project_info_link = Link::fromTextAndUrl(t('Publications in this Program'), $url);
    $np_pubs_link = $project_info_link->toRenderable();
    $rendered_link = $this->renderer->render($np_pubs_link);
    $build['wrapper']['grid_row']['pubs_in_this_program'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#value' => $rendered_link,
      '#attributes' => [
        'class' => [
          'np-pubs-in-this-program',
          'desktop:grid-col-3',
          'tablet:grid-col-6',
          'mobile-lg:grid-col-12',
        ],
        'onclick' => "window.location.href='". $url->toString(). "'",
        'style' => 'cursor:pointer;',
      ],
    ];

    $url = Url::fromUserInput( '/research/project-reports-by-program/' . $np_code);
    $project_info_link = Link::fromTextAndUrl(t('Project Annual Reports in this Program'), $url);
    $np_reports_link = $project_info_link->toRenderable();
    $rendered_link = $this->renderer->render($np_reports_link);
    $build['wrapper']['grid_row']['reports_in_this_program'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#value' => $rendered_link,
      '#attributes' => [
        'class' => [
          'np-reports-in-this-program',
          'desktop:grid-col-3',
          'tablet:grid-col-6',
          'mobile-lg:grid-col-12',
        ],
        'onclick' => "window.location.href='". $url->toString(). "'",
        'style' => 'cursor:pointer;',
      ],
    ];

    return $build;
  }

}
