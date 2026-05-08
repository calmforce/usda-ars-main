<?php

namespace Drupal\usda_ars_groups\Plugin\Block;

use Drupal\Core\Block\Annotation\Block;
use Drupal\Core\Session\AccountInterface;
use Drupal\usda_ars_groups\ArsGroupBlockTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\usda_ars_groups\ArsDropdownMenuBlockBase;

/**
 * Provides 'USDA ARS About Us Menu' block.
 *
 * @Block(
 *   id = "usda_ars_location_about_us_menu_block",
 *   admin_label = @Translation("USDA ARS Location About Us Menu Block"),
 *   category = @Translation("USDA ARS Blocks")
 * )
 */
class ArsLocationAboutUsMenuBlock extends ArsDropdownMenuBlockBase implements ContainerFactoryPluginInterface {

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

    if (!empty($this->group_path)) {

      $group_type = $this->group->bundle();
      if (in_array($group_type, ['city', 'hq_office', 'nat_prog_grp', 'nat_progrm'])) {
        return [];
      }

      $about_us_endpoints = [
        'about' => 'About Us',
        'about-us' => 'About Us',
        // Temporary removing link to the people page.
        // 'people' => 'People',
        'careers' => 'Careers',
        'news' => 'News',
      ];

      return $this->buildBlockRenderArray($about_us_endpoints, 'about-us-block');

    }
    return [];
  }

}
