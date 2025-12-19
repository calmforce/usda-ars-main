<?php

namespace Drupal\usda_ars_groups\Plugin\Block;

use Drupal\Core\Block\Annotation\Block;
use Drupal\Core\Database\Database;
use Drupal\Core\Database\Connection;
use Drupal\Core\Session\AccountInterface;
use Drupal\usda_ars_groups\ArsGroupBlockTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\usda_ars_groups\ArsDropdownMenuBlockBase;

/**
 * Provides 'USDA ARS Research Menu' block.
 *
 * @Block(
 *   id = "usda_ars_location_research_menu_block",
 *   admin_label = @Translation("USDA ARS Location Research Menu Block"),
 *   category = @Translation("USDA ARS Blocks")
 * )
 */
class ArsLocationResearchMenuBlock extends ArsDropdownMenuBlockBase implements ContainerFactoryPluginInterface {

  use ArsGroupBlockTrait;
  /**
   * The database connection to use for checking on software.
   *
   * @var \Drupal\Core\Database\Connection
   */
  protected $connection = NULL;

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
    if (!empty($this->group)) {
      $this->connection = Database::getConnection('default', 'default');
    }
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
      $research_endpoints = [
        'research' => 'Research',
        'research-projects' => 'Projects',
        'publications' => 'Publications',
        'collaborations' => 'Collaborations',
        'software' => 'Software',
//        'patents' => 'Patents',
      ];

      // Verifying that there are child software items that belong to the group.
      $grel_type = $group_type . '-group_media-software';

      $result = $this->connection->select('group_relationship_field_data', 'gr')
        ->fields('gr')
        ->condition('type', $grel_type)
        ->condition('gid', $this->groupId)
        ->execute()->fetchAll();

      if (empty($result)) {
        unset($research_endpoints['software']);
      }

      return $this->buildBlockRenderArray($research_endpoints, 'research-block');

    }
    return [];
  }

}
