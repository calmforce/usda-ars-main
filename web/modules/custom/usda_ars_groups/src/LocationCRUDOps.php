<?php

namespace Drupal\usda_ars_groups;

use Drupal\Core\Config\ConfigFactory;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\group\Entity\GroupInterface;
use Drupal\group\Entity\GroupRelationship;
use Drupal\group\Entity\GroupRelationshipInterface;
use Drupal\group\Plugin\Group\Relation\GroupRelationTypeManagerInterface;
use Drupal\node\Entity\Node;
use Drupal\node\NodeInterface;
use Drupal\path_alias\Entity\PathAlias;
use Symfony\Component\DependencyInjection\ContainerInterface;


/**
 * Location CRUD operations: insert, update, delete.
 */
class LocationCRUDOps implements ContainerInjectionInterface {

  /**
   * The configuration factory.
   */
  protected $configuration;

  /**
   * Entity type manager service.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Group relation type manager service.
   *
   * @var \Drupal\group\Plugin\Group\Relation\GroupRelationTypeManagerInterface
   */
  protected GroupRelationTypeManagerInterface $groupRelationManager;

  /**
   * @var \Drupal\Core\Entity\EntityStorageInterface
   */
  private \Drupal\Core\Entity\EntityStorageInterface $pathAliasStorage;

  /**
   * Default Group Nodes types and paths.
   *
   * @var array|string[]
   */
  private array $nodeSuffixes = [
    'about_us' => 'about-us',
    'careers' => 'careers',
    'collabs' => 'collaborations',
    'news' => 'news',
    'pubs' => 'publications',
    'projects' => 'research-projects',
    'software' => 'software',
    'staff' => 'people',
  ];

  /**
   * Constructs a LocationCRUDOps object.
   *
   * @param \Drupal\Core\Config\ConfigFactory $config_factory
   *   The configuration factory.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   Entity type manager service.
   * @param \Drupal\group\Plugin\Group\Relation\GroupRelationTypeManagerInterface $group_relation_manager
   */
  public function __construct(ConfigFactory $config_factory, EntityTypeManagerInterface $entity_type_manager, GroupRelationTypeManagerInterface $group_relation_manager) {
    $this->configuration = $config_factory;
    $this->entityTypeManager = $entity_type_manager;
    $this->groupRelationManager = $group_relation_manager;
    $this->pathAliasStorage = $this->entityTypeManager->getStorage('path_alias');
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('config.factory'),
      $container->get('entity_type.manager'),
      $container->get('group_relation_type.manager')
    );
  }

  /**
   * Responds to creation of a new Location entity.
   *
   * @param \Drupal\group\Entity\GroupInterface $group
   *   Group entity.
   *
   * @return void
   * @throws \Drupal\Core\Entity\EntityStorageException
   */
  public function onGroupInsert(GroupInterface $group) {
    /** @var \Drupal\group\Plugin\Group\Relation\GroupRelationTypeManagerInterface $group_relation_manager */
    //$group_relation_manager = \Drupal::service('group_relation_type.manager');

    // Get the group type.
    $group_type = $group->getGroupType();

    // Get installed plugins for this group type.
    $installed_plugins = $this->groupRelationManager->getInstalledIds($group_type);

    // Define nodes to create.
    $nodes_to_create = [
      [ 'type' => 'about_us',
        'title' => $group->label() . ': About Us',
      ],
      [ 'type' => 'news',
        'title' => $group->label() . ': News',
      ],
      [ 'type' => 'careers',
        'title' => $group->label() . ': Careers',
      ],
      [ 'type' => 'collabs',
        'title' => $group->label() . ': Collaborations',
      ],
      [ 'type' => 'projects',
        'title' => $group->label() . ': Research Projects',
      ],
      [ 'type' => 'pubs',
        'title' => $group->label() . ': Publications',
      ],
      [ 'type' => 'software',
        'title' => $group->label() . ': Software',
      ],
      [ 'type' => 'staff',
        'title' => $group->label() . ': Staff Listing',
      ],
    ];

    // Get the current group alias.
    $group_aliases = $this->pathAliasStorage->loadByProperties([
      'path' => '/group/' . $group->id(),
    ]);
    $group_alias = !empty($group_aliases) ? reset($group_aliases)->getAlias() : '/group/' . $group->id();

    foreach ($nodes_to_create as $node_data) {
      // Create the node.
      $node = Node::create($node_data + [
          'uid' => \Drupal::currentUser()->id(),
          'status' => 1,
        ]);
      $node->save();

      // Check if this node type can be added to the group.
      $plugin_id = 'group_node:' . $node->bundle();

      if (in_array($plugin_id, $installed_plugins)) {
        // Create the group relationship.
        $group_relationship_type_id = $group_type->id() . '-group_node-' . $node->bundle();

        $group_relationship = GroupRelationship::create([
          'type' => $group_relationship_type_id,
          'gid' => $group->id(),
          'entity_id' => $node->id(),
          'uid' => \Drupal::currentUser()->id(),
        ]);
        $group_relationship->save();
      }
      // Create new alias.
      $this->createGroupNodeAlias( $group_alias, $node);
    }

  }

  /**
   * Responds to deletion of a GroupRelationship entity.
   *
   * @param \Drupal\group\Entity\GroupRelationshipInterface $entity
   *   GroupRelationship entity.
   *
   * @return void
   * @throws \Drupal\Core\Entity\EntityStorageException
   */
  public function onGroupRelationshipDelete(GroupRelationshipInterface $entity) {
    if (strpos($entity->getPluginId(), 'group_node:') === 0) {

      $group = $entity->getGroup();
      $node = $entity->getEntity();

      // Check if group exists and is being deleted.
      // During group deletion, the group still exists but will be deleted.
      if ($group && $node instanceof Node) {
        // Only delete nodes of certain types.
        $node_types_to_delete = ['about_us', 'news', 'careers', 'collabs', 'projects', 'pubs', 'software', 'staff'];

        if (in_array($node->bundle(), $node_types_to_delete)) {
          // Delete the node.
          \Drupal::logger('usda_ars_groups')
            ->info('Deleting node "@title" (type: @type) from group "@group"', [
              '@title' => $node->label(),
              '@type' => $node->bundle(),
              '@group' => $group->label(),
            ]);

          $node->delete();
        }
      }
    }
  }

  /**
   * Responds to insertion of a GroupRelationship entity.
   *
   * @param \Drupal\group\Entity\GroupRelationshipInterface $entity
   *   GroupRelationship entity.
   *
   * @return void
   * @throws \Drupal\Core\Entity\EntityStorageException
   */
  public function onGroupRelationshipInsert(GroupRelationshipInterface $entity) {
    $entity_plugin = $entity->getPluginId();
    if (str_starts_with($entity_plugin, 'subgroup:') || str_starts_with($entity_plugin, 'group_node:')) {

      $parent = $entity->getGroup();
      $child = $entity->getEntity();
      // Get the parent group alias.
      $parent_aliases = $this->pathAliasStorage->loadByProperties([
        'path' => '/group/' . $parent->id(),
      ]);
      $parent_alias = !empty($parent_aliases) ? reset($parent_aliases)->getAlias() : '/group/' . $parent->id() . '/';
      $child_entity_type = $child->getEntityTypeId();
      if ($child_entity_type !== 'node') {
        $child_aliases = $this->pathAliasStorage->loadByProperties([
          'path' => '/group/' . $child->id(),
        ]);
      }
      else {
        $child_aliases = $this->pathAliasStorage->loadByProperties([
          'path' => '/node/' . $child->id(),
        ]);
      }

      $childPathAlias = !empty($child_aliases) ? reset($child_aliases) : NULL;
      if ($childPathAlias) {
        $default_alias = $child_entity_type == 'group' ? '/group/' . $child->id() : '/node/' . $child->id() ;
        $child_alias = !empty($childPathAlias) ? $childPathAlias->getAlias() : $default_alias;
        $new_child_alias = $parent_alias . $child_alias;
        $childPathAlias->setAlias($new_child_alias);
        $childPathAlias->save();
      }
      if (in_array($child->bundle(), ['area', 'rsch_center', 'resrch_unit'])) {
        // Update all related node aliases for default location content nodes.
        $this->updateGroupNodeAliases($child);
      }
    }
  }

  /**
   * Responds to update of a PathAlias entity.
   *
   * @param \Drupal\path_alias\Entity\PathAlias $path_alias
   *
   * @return void
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   * @throws \Drupal\Core\Entity\EntityStorageException
   */
  public function onGroupPathAliasUpdate(PathAlias $path_alias): void {
    $group_id = $this->getGroupIdFromPath($path_alias->getPath());
    if ($group_id) {
      /** @var GroupInterface $group */
      $group = $this->entityTypeManager->getStorage('group')->load($group_id);
      if ($group && in_array($group->bundle(), ['area', 'rsch_center', 'resrch_unit'])) {
        // Update all related node aliases
        $this->updateGroupNodeAliases($group);
      }
    }
  }

  /**
   * Updates aliases of a Group Nodes.
   *
   * @param \Drupal\group\Entity\GroupInterface $group
   *
   * @return void
   *
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   * @throws \Drupal\Core\Entity\EntityStorageException
   */
  protected function updateGroupNodeAliases(GroupInterface $group) {

    $group_relationship_storage = $this->entityTypeManager->getStorage('group_relationship');

    // Get the current group alias.
    $group_aliases = $this->pathAliasStorage->loadByProperties([
      'path' => '/group/' . $group->id(),
    ]);
    $group_alias = !empty($group_aliases) ? reset($group_aliases)->getAlias() : '/group/' . $group->id();

    // Get all node relationships for this group.
    $relationships = $group_relationship_storage->loadByProperties(['gid' => $group->id()]);

    foreach ($relationships as $relationship) {
      if (strpos($relationship->getPluginId(), 'group_node:') === 0) {
        $node = $relationship->getEntity();

        if ($node instanceof Node) {
          if (!in_array($node->bundle(), array_keys( $this->nodeSuffixes))) {
            continue;
          }
          // Get current node alias.
          $node_aliases = $this->pathAliasStorage->loadByProperties(['path' => '/node/' . $node->id()]);

          if (!empty($node_aliases)) {
            $node_alias = reset($node_aliases);
            $current_alias = $node_alias->getAlias();
            // Create new alias with updated group path
            $new_alias = $group_alias . '/' .  $this->nodeSuffixes[$node->bundle()];
            $node_alias->setAlias($new_alias);
            $node_alias->save();

            \Drupal::logger('usda_ars_groups')->info('Updated alias for node @id: @old -> @new', [
              '@id' => $node->id(),
              '@old' => $current_alias,
              '@new' => $new_alias,
            ]);
          }
          else {
            // Create new alias.
            $this->createGroupNodeAlias( $group_alias, $node);
          }
        }
      }
    }
  }

  /**
   * Creates Node alias given the group one.
   *
   * @param string $group_alias
   * @param \Drupal\node\NodeInterface $node
   *
   * @return void
   * @throws \Drupal\Core\Entity\EntityStorageException
   */
  protected function createGroupNodeAlias(string $group_alias, NodeInterface $node) {
    $node_alias = $group_alias . '/' . $this->nodeSuffixes[$node->bundle()];
    $path_alias = PathAlias::create([
      'path' => '/node/' . $node->id(),
      'alias' => $node_alias,
      'langcode' => $node->language()->getId(),
    ]);
    $path_alias->save();

    \Drupal::logger('usda_ars_groups')->info('Created alias for node ID @id: @new', [
      '@id' => $node->id(),
      '@new' => $node_alias,
    ]);
  }

  /**
   * Helper function to extract group ID from path.
   *
   * @param string $path
   *   The entity path.
   *
   * @return mixed|null
   */
  protected function getGroupIdFromPath(string $path) {
    if (preg_match('/^\/group\/(\d+)$/', $path, $matches)) {
      return $matches[1];
    }
    return NULL;
  }

}
