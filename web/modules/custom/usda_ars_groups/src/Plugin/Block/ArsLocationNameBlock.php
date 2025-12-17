<?php

namespace Drupal\usda_ars_groups\Plugin\Block;

use Drupal\Core\Block\Annotation\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\group\Entity\GroupInterface;
use Drupal\usda_ars_groups\ArsGroupBlockTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides 'USDA ARS Location Info' block.
 *
 * @Block(
 *   id = "usda_ars_location_name_block",
 *   admin_label = @Translation("USDA ARS Location Name Block"),
 *   category = @Translation("USDA ARS Blocks")
 * )
 */
class ArsLocationNameBlock extends BlockBase implements ContainerFactoryPluginInterface {

  use ArsGroupBlockTrait;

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
      $plugin_definition
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getCacheMaxAge() {
    return 0;
  }

  /**
   * {@inheritdoc}
   */
  public function access(AccountInterface $account, $return_as_object = FALSE) {
    $access = $this->blockAccess($account);
    return $return_as_object ? $access : $access->isAllowed();
  }

  /**
   * {@inheritdoc}
   */
  public function build() {
    if (!empty($this->group)) {
      $build['wrapper'] = [
        '#type' => 'container',
        '#prefix' => "<div id='location-$this->groupId-name-block-container'>",
        '#suffix' => '</div>',
        '#attributes' => [
          'class' => [
            'location-name-block-container',
            'container',
          ],
        ],
        '#cache' => [
          'max-age' => 0,
        ],
        '#create_placeholder' => FALSE,
      ];

      $group_name = $this->group->label();
      $address_field = $this->group->field_address;
      if (!empty($address_field)) {
        $address = $address_field[0];
      }
      if (!empty($address)) {
        $group_name .= ': ' . $address->getLocality() . ', ' . $address->getAdministrativeArea();
      }

      $build['wrapper']['header_location_name'] = [
        '#type' => 'html_tag',
        '#tag' => 'h3',
        '#value' => $group_name,
        '#attributes' => [
          'class' => 'header-location-name',
        ],
      ];

      return $build;
    }
    return [];
  }

}
