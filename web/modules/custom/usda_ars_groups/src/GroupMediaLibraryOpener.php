<?php

namespace Drupal\usda_ars_groups;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\group\Entity\GroupInterface;
use Drupal\group\Entity\GroupRelationship;
use Drupal\media_library\MediaLibraryOpenerInterface;
use Drupal\media_library\MediaLibraryState;
use Drupal\usda_ars_groups\ArsGroupBlockTrait;
use Symfony\Component\HttpFoundation\RequestStack;
use Drupal\Core\Routing\RouteProviderInterface;
use Drupal\Core\Path\CurrentPathStack;

/**
 * Decorates the media library opener for field widgets to support Groups.
 */
class GroupMediaLibraryOpener implements MediaLibraryOpenerInterface {

  use ArsGroupBlockTrait;

  /**
   * The decorated service.
   *
   * @var \Drupal\media_library\MediaLibraryOpenerInterface
   */
  protected $innerService;

  /**
   * The entity type manager.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * The request stack.
   *
   * @var \Symfony\Component\HttpFoundation\RequestStack
   */
  protected $requestStack;

  /**
   * The route provider.
   *
   * @var \Drupal\Core\Routing\RouteProviderInterface
   */
  protected $routeProvider;

  /**
   * The current path.
   *
   * @var \Drupal\Core\Path\CurrentPathStack
   */
  protected $currentPath;

  /**
   * Constructs a new GroupMediaLibraryOpener.
   *
   * @param \Drupal\media_library\MediaLibraryOpenerInterface $inner_service
   *   The decorated service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Symfony\Component\HttpFoundation\RequestStack $request_stack
   *   The request stack.
   * @param \Drupal\Core\Routing\RouteProviderInterface $route_provider
   *   The route provider.
   * @param \Drupal\Core\Path\CurrentPathStack $current_path
   *   The current path.
   */
  public function __construct(MediaLibraryOpenerInterface $inner_service, EntityTypeManagerInterface $entity_type_manager, RequestStack $request_stack, RouteProviderInterface $route_provider, CurrentPathStack $current_path) {
    $this->innerService = $inner_service;
    $this->entityTypeManager = $entity_type_manager;
    $this->requestStack = $request_stack;
    $this->routeProvider = $route_provider;
    $this->currentPath = $current_path;
    // Calling ArsGroupBlockTrait function.
    $this->setGroupFromRoute();
  }

  /**
   * {@inheritdoc}
   */
  public function checkAccess(MediaLibraryState $state, AccountInterface $account) {
    // First, check if the original opener allows access.
    $access = $this->innerService->checkAccess($state, $account);

    if ($access->isAllowed()) {
      return $access;
    }

    // If denied, check if it's a group-related access issue.
    $parameters = $state->getOpenerParameters();
    $entity_type_id = $parameters['entity_type_id'] ?? NULL;
    $entity_id = $parameters['entity_id'] ?? NULL;
    $bundle = $parameters['bundle'] ?? NULL;
    $group_id_parameter = $parameters['group_id'] ?? NULL;

    if ($entity_type_id && $bundle) {
      // If we have a group ID from the opener parameters, use it.
      if ($group_id_parameter) {
        $group = $this->entityTypeManager->getStorage('group')->load($group_id_parameter);
        if ($group instanceof GroupInterface) {
          // Check if the user can create/update this type of content in this group.
          $plugin_id = "group_$entity_type_id:$bundle";
          if ($group->hasPermission($entity_id ? "update any $plugin_id entity" : "create $plugin_id entity", $account)) {
            return AccessResult::allowed()
              ->cachePerPermissions()
              ->addCacheContexts(['url.query_args'])
              ->addCacheableDependency($group);
          }
          // Also check for 'own' permission if editing.
          if ($entity_id) {
            /** @var \Drupal\Core\Entity\ContentEntityInterface $entity */
            $entity = $this->entityTypeManager->getStorage($entity_type_id)->load($entity_id);
            if ($entity && $entity->getOwnerId() == $account->id() && $group->hasPermission("update own $plugin_id entity", $account)) {
              return AccessResult::allowed()
                ->cachePerPermissions()
                ->addCacheContexts(['url.query_args'])
                ->addCacheableDependency($group)
                ->addCacheableDependency($entity);
            }
          }
        }
      }

      // If we are editing an existing entity, check group permissions on it.
      if ($entity_id) {
        /** @var \Drupal\Core\Entity\ContentEntityInterface $entity */
        $entity = $this->entityTypeManager->getStorage($entity_type_id)->load($entity_id);
        if ($entity) {
          // Check if this entity belongs to any group.
          /** @var \Drupal\group\Entity\Storage\GroupRelationshipStorageInterface $group_relationship_storage */
          $group_relationship_storage = $this->entityTypeManager->getStorage('group_relationship');
          $group_relationships = $group_relationship_storage->loadByEntity($entity);
          foreach ($group_relationships as $group_relationship) {
            $group = $group_relationship->getGroup();
            // In Group v3, permissions for content are typically:
            // "update any group_node:{bundle} entity"
            $plugin_id = $group_relationship->getPluginId();
            if ($group->hasPermission("update any $plugin_id entity", $account) ||
                ($entity->getOwnerId() == $account->id() && $group->hasPermission("update own $plugin_id entity", $account))) {
              return AccessResult::allowed()
                ->cachePerPermissions()
                ->addCacheContexts(['url.query_args', 'headers:referer'])
                ->addCacheableDependency($group)
                ->addCacheableDependency($entity);
            }
          }
        }
      }
      else {
        // For new entities, try to find the group from the current request.
        $request = $this->requestStack->getCurrentRequest();
        $group = $request->attributes->get('group');

        if (!$group instanceof GroupInterface && $request->attributes->has('group')) {
          $group_id = $request->attributes->get('group');
          if (is_scalar($group_id)) {
            $group = $this->entityTypeManager->getStorage('group')->load($group_id);
          }
        }

        if (!$group instanceof GroupInterface) {
          // Check query parameters.
          $group_id = $request->query->get('group');
          if ($group_id) {
            $group = $this->entityTypeManager->getStorage('group')->load($group_id);
          }
        }

        // If still no group, try to get it from the referrer.
        // This is often needed in AJAX requests where the group context is in the URL of the parent page.
        if (!$group instanceof GroupInterface && ($request->isXmlHttpRequest() || $request->query->has('ajax_form'))) {
          // Check if the current path contains the group ID (e.g. for AJAX calls that keep the path).
          $path = $this->currentPath->getPath();
          if (preg_match('/\/group\/(\d+)/', $path, $matches)) {
            $group = $this->entityTypeManager->getStorage('group')->load($matches[1]);
          }

          if (!$group instanceof GroupInterface) {
            $referer = $request->headers->get('referer');
            if ($referer) {
              // Match the referer URL to get the group.
              try {
                $referer_path = parse_url($referer, PHP_URL_PATH);
                if ($referer_path) {
                  // Remove the script name if it's there (e.g. /index.php/group/1).
                  $script_name = $request->getScriptName();
                  if ($script_name && strpos($referer_path, $script_name) === 0) {
                    $referer_path = substr($referer_path, strlen($script_name));
                  }

                  $referer_url = Url::fromUserInput($referer_path);
                  if ($referer_url->isRouted()) {
                    $route_params = $referer_url->getRouteParameters();
                    if (isset($route_params['group'])) {
                      $group = $this->entityTypeManager->getStorage('group')->load($route_params['group']);
                    }
                    elseif (isset($route_params['entity_id']) && isset($route_params['entity_type_id'])) {
                      // Try to find group from the entity in the referrer.
                      $referer_entity = $this->entityTypeManager->getStorage($route_params['entity_type_id'])->load($route_params['entity_id']);
                      if ($referer_entity) {
                        /** @var \Drupal\group\Entity\Storage\GroupRelationshipStorageInterface $group_relationship_storage */
                        $group_relationship_storage = $this->entityTypeManager->getStorage('group_content');
                        $group_relationships = $group_relationship_storage->loadByEntity($referer_entity);
                        foreach ($group_relationships as $group_relationship) {
                          $group = $group_relationship->getGroup();
                          break;
                        }
                      }
                    }
                  }
                }
              }
              catch (\Exception $e) {
                // Ignore errors in referrer parsing.
              }
            }
          }
        }

        if ($group instanceof GroupInterface) {
          // Check if the user can create this type of content in this group.
          // The plugin ID for group nodes is usually 'group_node:BUNDLE'.
          $plugin_id = "group_$entity_type_id:$bundle";
          if ($group->hasPermission("create $plugin_id entity", $account)) {
            return AccessResult::allowed()
              ->cachePerPermissions()
              ->addCacheContexts(['url.query_args', 'headers:referer'])
              ->addCacheableDependency($group);
          }
        }
      }
    }

    return $access;
  }

  /**
   * {@inheritdoc}
   */
  public function getSelectionResponse(MediaLibraryState $state, array $selected_ids) {
    return $this->innerService->getSelectionResponse($state, $selected_ids);
  }

  /**
   * Provides Group ID found from the route.
   *
   * @return integer|null
   *   The Group ID if found.
   */
  public function getGroupID(): ?int {
    if (empty($this->group)) {
      return NULL;
    }
    else {
      return $this->group->id();
    }
  }

  /**
   * Provides Group found from the route.
   *
   * @return integer|null
   *   The Group if found.
   */
  public function getGroup(): GroupInterface|null {
    if (empty($this->group)) {
      return NULL;
    }
    else {
      return $this->group;
    }
  }

}
