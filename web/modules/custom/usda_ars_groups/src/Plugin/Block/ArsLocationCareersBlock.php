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
 * Provides 'USDA ARS Location Careers' block.
 *
 * @Block(
 *   id = "usda_ars_location_careers_block",
 *   admin_label = @Translation("USDA ARS Location Careers Block"),
 *   category = @Translation("USDA ARS Blocks")
 * )
 */
class ArsLocationCareersBlock extends BlockBase implements ContainerFactoryPluginInterface {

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
    $address = $this->group->field_address[0];

    if (!empty($address)) {
      $build['wrapper'] = [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#prefix' => "<div id='location-$this->groupId-careers-block-container' class='location-careers-block-container'>",
        '#suffix' => '</div>',
        '#attributes' => [
          'class' => [
            'location-careers-block-container-row',
          ],
        ],
        '#cache' => [
          'max-age' => 0,
        ],
      ];
      $build['wrapper']['title'] = [
        '#type' => 'html_tag',
        '#tag' => 'h2',
        '#value' => 'Current Career Opportunities',
        '#attributes' => [
          'class' => [
            'location-careers-block-title',
            'grid-row',
          ],
        ],
      ];
      $build['wrapper']['subtitle'] = [
        '#type' => 'markup',
        '#markup' => 'The links below are to current ARS job openings listed at the official job site of the US Federal Government, USAJOBS.',
        '#prefix' => "<div class='location-careers-block-subtitle'><p>",
        '#suffix' => '</p></div>',
        '#attributes' => [
          'class' => [
            'location-careers-block-subtitle',
            'grid-row',
          ],
        ],
      ];
      $state = $address->getAdministrativeArea();
      $city = $address->getLocality();

      $url = Url::fromUri('https://arscareers.usajobs.gov/Search/Results?l=' . $city . ',' . $state);
      $city_jobs_link = Link::fromTextAndUrl(t("ARS openings in $city, $state"), $url);
      $city_jobs_link = $city_jobs_link->toRenderable();
      $rendered_link = $this->renderer->render($city_jobs_link);

      $build['wrapper']['city_jobs_link'] = [
        '#prefix' => "<div id='location-$this->groupId-careers-city-jobs-link'>",
        '#suffix' => '</div><br>',
        '#markup' => $rendered_link,
        '#attributes' => [
          'class' => [
            'location-careers-city-jobs-link',
            'grid-row',
          ],
        ],
      ];
      $url = Url::fromUri('https://arscareers.usajobs.gov/Search/Results?l=' . $state);
      $state_jobs_link = Link::fromTextAndUrl(t("ARS openings in $state"), $url);
      $state_jobs_link = $state_jobs_link->toRenderable();
      $rendered_link = $this->renderer->render($state_jobs_link);

      $build['wrapper']['state_jobs_link'] = [
        '#prefix' => "<div id='location-$this->groupId-careers-state-jobs-link' class='location-careers-state-jobs-link'>",
        '#suffix' => '</div><br>',
        '#markup' => $rendered_link,
        '#attributes' => [
          'class' => [
            'location-careers-state-jobs-link',
            'grid-row',
          ],
        ],
      ];
      $url = Url::fromUri('https://arscareers.usajobs.gov/');
      $ars_jobs_link = Link::fromTextAndUrl(t('ARS openings nationwide'), $url);
      $ars_jobs_link = $ars_jobs_link->toRenderable();
      $rendered_link = $this->renderer->render($ars_jobs_link);

      $build['wrapper']['ars_jobs_link'] = [
        '#prefix' => "<div id='location-$this->groupId-careers-ars-jobs-link' class='location-careers-ars-jobs-link'>",
        '#suffix' => '</div><br>',
        '#markup' => $rendered_link,
        '#attributes' => [
          'class' => [
            'location-careers-ars-jobs-link',
            'grid-row',
          ],
        ],
      ];
      $url = Url::fromUri('https://www.ars.usda.gov/work-with-us/');
      $ars_careers_page_link = Link::fromTextAndUrl(t('Agency Career Page'), $url);
      $ars_careers_page_link = $ars_careers_page_link->toRenderable();
      $rendered_link = $this->renderer->render($ars_careers_page_link);

      $build['wrapper']['ars_careers_page_link'] = [
        '#prefix' => "<div id='location-$this->groupId-careers-ars-jobs-link' class='location-careers-agency-jobs-page-link'>",
        '#suffix' => '</div>',
        '#markup' => 'For more information about careers at ARS, please see the ' . $rendered_link . '.',
        '#attributes' => [
          'class' => [
            'location-careers-agency-jobs-page-link',
            'grid-row',
          ],
        ],
      ];
      return $build;
    }
    return [];
  }

}
