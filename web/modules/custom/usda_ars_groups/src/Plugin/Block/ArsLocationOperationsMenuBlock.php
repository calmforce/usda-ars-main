<?php

namespace Drupal\usda_ars_groups\Plugin\Block;

use Drupal\Core\Block\Annotation\Block;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\group\Plugin\Block\GroupOperationsBlock;
use Drupal\group\Plugin\Group\Relation\GroupRelationInterface;
use Drupal\group\Plugin\Group\Relation\GroupRelationTypeManagerInterface;
use Drupal\usda_ars_groups\ArsGroupBlockTrait;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;

/**
 * Provides 'USDA ARS Operations Menu' block.
 *
 * @Block(
 *   id = "usda_ars_location_operations_menu_block",
 *   admin_label = @Translation("USDA ARS Location Operations Menu Block"),
 *   category = @Translation("USDA ARS Blocks")
 * )
 */
class ArsLocationOperationsMenuBlock extends GroupOperationsBlock implements ContainerFactoryPluginInterface {

  use ArsGroupBlockTrait;

  /**
   * {@inheritdoc}
   *
   * @param array $configuration
   *   The configuration array.
   * @param string $plugin_id
   *   The plugin ID.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\group\Plugin\Group\Relation\GroupRelationTypeManagerInterface $plugin_manager
   *   The group relation type manager.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   The module handler.
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, GroupRelationTypeManagerInterface $plugin_manager, ModuleHandlerInterface $module_handler) {
    parent::__construct($configuration, $plugin_id, $plugin_definition, $plugin_manager, $module_handler);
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
      $container->get('group_relation_type.manager'),
      $container->get('module_handler')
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

    if (!empty($this->group_path && $this->group)) {
      $build = $links = [];
      $cacheable_metadata = new CacheableMetadata();
      $cacheable_metadata->setCacheContexts(['user.group_permissions']);
      // Retrieve the operations and cacheable metadata from the plugins.
      foreach ($this->group->getGroupType()->getInstalledPlugins() as $plugin) {
        assert($plugin instanceof GroupRelationInterface);
        $plugin_id = $plugin->getPluginId();
        if (in_array($plugin_id, ['group_node:about_us', 'group_node:careers', 'group_node:collabs', 'group_node:news', 'group_node:projects', 'group_node:pubs', 'group_node:software', 'group_node:staff'])
          || ($this->group->bundle() == 'city' && !str_contains($plugin_id, 'subgroup') && $plugin_id != 'group_membership')) {
          continue;
        }
        $operation_provider = $this->pluginManager->getOperationProvider($plugin->getRelationTypeId());
        $operations = $operation_provider->getGroupOperations($this->group);
        if (count($operations) == 2 && str_contains(array_key_last($operations), 'groupmedia')) {
          unset($operations[array_key_last($operations)]);
        }
        $cacheable_metadata = $cacheable_metadata->merge(CacheableMetadata::createFromRenderArray($operations));
        unset($operations['#cache']);
        $links += $operations;
      }

      if ($links) {
        // Allow modules to alter the collection of gathered links.
        $this->moduleHandler->alter('group_operations', $links, $this->group);
        // Sort the operations by weight.
        uasort($links, '\Drupal\Component\Utility\SortArray::sortByWeightElement');
        // Create an operations element with all the links.
        //$build['#type'] = 'operations';
        $build['#theme'] = 'links__node__node';
        $build['#links'] = $links;
      }
      return $build;
    }
    return [];
  }

}
