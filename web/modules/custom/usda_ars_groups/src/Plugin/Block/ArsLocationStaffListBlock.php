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
 * Provides 'USDA ARS Location Staff' block.
 *
 * @Block(
 *   id = "usda_ars_location_staff_list_block",
 *   admin_label = @Translation("USDA ARS Location Staff List Block"),
 *   category = @Translation("USDA ARS Blocks")
 * )
 */
class ArsLocationStaffListBlock extends BlockBase implements ContainerFactoryPluginInterface {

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
      $modecodes = explode('-', $group_modecode);
      $argument = '';
      if ($this->group->bundle() == 'area') {
        $argument = $modecodes[0] . '01';
        $title = 'Office of the Area Director Staff';
      }
      else {
        foreach ($modecodes as $code) {
          if ($code != '00') {
            $argument .= $code;
          }
        }
        $title = 'Researchers and Staff';
      }
      $view = Views::getView('aris_solr_data');
      $view->setArguments([$argument]);
      // Obtain the current user object
      $current_user = \Drupal::currentUser();
      // Check if the user is authenticated
      if ($current_user->isAuthenticated()) {
        // User is logged in (authenticated)
        $view_build = $view->buildRenderable('staff_listing_auth_user_block');
      } else {
        // User is not logged in (anonymous)
        $view_build = $view->buildRenderable('staff_listing_anon_user_block');
      }

      $list = View::preRenderViewElement($view_build);
      /* Here is the entire view as a list of Staff,
      usage: $build['wrapper']['staff_list'] = $list;
      */

      if (!empty($list)) {

        $build['title'] = [
          '#type' => 'html_tag',
          '#tag' => 'h2',
          '#value' => $title,
        ];
        $build['wrapper'] = [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#prefix' => "<div id='location-$this->groupId-staff-block-container' class='location-staff-block-container'>",
          '#suffix' => '</div>',
          '#attributes' => [
            'class' => [
              'location-staff-block-container-row',
            ],
          ],
          '#cache' => [
            'max-age' => 0,
          ],
        ];

        $leader = $this->group->field_research_leader->value;
        $leader_title = $this->group->field_leader_title->value;
        $leader_line = 'The ' . '<span class="staff-list-leader-title">' . $leader_title . '</span>' . ' is ' . $leader . '.';
        $build['wrapper']['leader'] = [
          '#type' => 'markup',
          '#markup' => $leader_line,
          '#prefix' => "<h3 class='location-staff-list-leader-line'>",
          '#suffix' => '</h3>',
          '#attributes' => [
            'class' => [
              'location-staff-block-container-row',
            ],
          ],
        ];

        $build['wrapper']['staff_list'] = $list;

      }
      return $build;
    }
    return [];
  }

}
