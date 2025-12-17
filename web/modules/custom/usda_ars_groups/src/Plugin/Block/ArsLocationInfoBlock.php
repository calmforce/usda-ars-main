<?php

namespace Drupal\usda_ars_groups\Plugin\Block;

use Drupal\Core\Block\Annotation\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Url;
use Drupal\group\Entity\GroupInterface;
use Drupal\usda_ars_groups\ArsGroupBlockTrait;
use Drupal\usda_ars_groups\ArsLocationHierarchyProvider;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides 'USDA ARS Location Info' block.
 *
 * @Block(
 *   id = "usda_ars_location_info_block",
 *   admin_label = @Translation("USDA ARS Location Info Block"),
 *   category = @Translation("USDA ARS Blocks")
 * )
 */
class ArsLocationInfoBlock extends BlockBase implements ContainerFactoryPluginInterface {

  use ArsGroupBlockTrait;

  /**
   * The usda_ars_groups location hierarchy provider.
   *
   * @var \Drupal\usda_ars_groups\ArsLocationHierarchyProvider
   */
  protected ArsLocationHierarchyProvider $locationHierarchy;

  /**
   * The group ID.
   *
   * @var int
   */
  protected int $groupId = 0;

  /**
   * The Group.
   *
   * @var \Drupal\group\Entity\GroupInterface|mixed
   */
  protected GroupInterface $group;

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
  public function __construct(array $configuration, $plugin_id, $plugin_definition, ArsLocationHierarchyProvider $location_hierarchy) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->locationHierarchy = $location_hierarchy;
    // Calling ArsGroupBlockTrait function.
    $this->setGroupFromRoute();
    if (!empty($this->group)) {
      $this->locationHierarchy->init($this->group);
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
      $container->get('usda_ars_groups.locations_hierarchy_provider')
    );
  }

  /**
   * {@inheritdoc}
   */
  public function build() {
    if (!empty($this->group)) {
      $build['wrapper'] = [
        '#type' => 'container',
        '#prefix' => "<div id='location-$this->groupId-info-block-container'>",
        '#suffix' => '</div>',
        '#attributes' => [
          'class' => [
            'location-info-block-container',
            'container',
          ],
        ],
        '#cache' => [
          'max-age' => 0,
        ],
      ];

      $group_name = $this->locationHierarchy->getLocationNameLine();
      if (!empty($group_name)) {
        $build['wrapper']['location_name'] = [
          '#type' => 'html_tag',
          '#tag' => 'div',
          '#value' => $group_name,
          '#attributes' => [
            'class' => 'location-name',
            'id' => 'location_name',
          ],
        ];
      }

      $leader_line = $this->locationHierarchy->getLocationLeader();
      $build['wrapper']['leader'] = [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#value' => $leader_line,
        '#attributes' => [
          'class' => 'location-leader',
          'id' => 'location_leader',
        ],
      ];

      $build['wrapper']['address'] = [
        '#type' => 'html_tag',
        '#tag' => 'div',
        '#attributes' => [
          'class' => 'location-address',
          'id' => 'location_address',
        ],
      ];

      $email = $this->locationHierarchy->getEmail();
      if (!empty($email)) {
        $build['wrapper']['address']['email'] = [
          '#prefix' => '<div id="location-email" class="location-email">Email: ',
          '#suffix' => '</div>',
          '#type' => 'link',
          '#url' => Url::fromUri('mailto:' . $email . '?Subject=From ARS website'),
          '#title' => $email,
          '#options' => [
            'attributes' => [
              'class' => 'location-email-link',
              'target' => '_blank'
            ]
          ],
        ];
      }

      $address_block = $this->locationHierarchy->getAddress();
      $build['wrapper']['address']['markup'] = [
        '#markup' => $address_block,
        '#allowed_tags' => ['br'],
      ];

      return $build;
    }
    return [];
  }

}
