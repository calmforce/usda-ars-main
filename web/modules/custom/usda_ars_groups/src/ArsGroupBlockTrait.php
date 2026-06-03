<?php

namespace Drupal\usda_ars_groups;

use Drupal\group\Entity\GroupInterface;
use Drupal\views\Element\View;
use Drupal\views\Views;

/**
 * Defines a base Group block implementation that ARS Group blocks plugins will extend.
 */
trait ArsGroupBlockTrait {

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
   * The group path.
   *
   * @var string
   */
  protected string $group_path = '';

  /**
   * Sets the group information based on the current route or path.
   *
   * This method determines the group entity or information related to the
   * current route or URL path by checking various patterns and route parameters.
   * It processes the route or path to extract relevant data and associates it
   * with the group object, its ID, and its path alias.
   *
   * @return void
   */
  public function setGroupFromRoute() {
    // Get Group ID from path.
    $route_match = \Drupal::routeMatch();
    $route_name = $route_match->getRouteName();
    if (empty($route_name) || $route_name == 'system.404') {
      return;
    }
    if (in_array($route_name, [
      'entity.group.canonical',
      'entity.node.canonical',
      'entity.node.edit_form',
      'entity.node.add',
      'entity.group.edit_form',
      'entity.group.add',
      ])) {
      if (str_contains($route_name, 'entity.group')) {
        $group = $route_match->getParameter('group');
      }
      else {
        $node = $route_match->getParameter('node');
        $storage = \Drupal::entityTypeManager()->getStorage('group_relationship');
        if ($relationships = $storage->loadByEntity($node)) {
          if (is_array($relationships)) {
            $group = array_values($relationships)[0]->getGroup();
          }
        }
      }
    }
    else {
      $path = \Drupal::request()->getPathInfo();
      $path_parts = explode('/', $path);
      if ($path_parts[1] == 'people-locations' && $path_parts[2] == 'person' && is_numeric($path_parts[3])) {
        $person_id = $path_parts[3];
        $modecode = $this->getModecodeByPersonId($person_id);
      }
      elseif ($path_parts[1] == 'research' && $path_parts[2] == 'project' && is_numeric($path_parts[3])) {
        $project_id = $path_parts[3];
        $modecode = $this->getModecodeByProjectId($project_id);
      }
      elseif ($path_parts[1] == 'research' && $path_parts[2] == 'publications' && $path_parts[3] == 'publication' && is_numeric($path_parts[4])) {
        $pub_id = $path_parts[4];
        $modecode = $this->getModecodeByPubId($pub_id);
      }
      elseif ($path_parts[1] == 'group' && is_numeric($path_parts[2])) {
        $group_id = $path_parts[2];
        $group = \Drupal::entityTypeManager()->getStorage('group')->load($group_id);
      }
      elseif ($path_parts[1] == 'research') {
        if ($path_parts[2] == 'projects' && is_numeric($path_parts[3])) {
          $modecode_compact = $path_parts[3];
        }
        elseif ($path_parts[2] == 'publications' && $path_parts[3] == 'find-a-publication' && is_numeric($path_parts[4])) {
          $modecode_compact = $path_parts[4];
        }
        if (!empty($modecode_compact)) {
          $modecode_array = str_split($modecode_compact, 2);
          $modecode = implode('-', $modecode_array);
          if(count($modecode_array) == 2) {
            $modecode = $modecode . '-00-00';
          }
          elseif (count($modecode_array) == 3) {
            $modecode = $modecode . '-00';
          }
          elseif (count($modecode_array) == 1) {
            $modecode = $modecode . '-00-00-00';
          }
        }
      }
      if (!empty($modecode) && empty($group)) {
        $group_storage = \Drupal::entityTypeManager()->getStorage('group');
        $group_array = $group_storage->loadByProperties(['field_modecode' => $modecode]);
        if (!empty($group_array)) {
          $group = array_values($group_array)[0];
        }
      }
    }
    if (!empty($group) && $group->bundle() != 'headquarters') {
      $group_id = $group->id();
      if ($group_id != $this->groupId) {
        $this->groupId = $group_id;
        $this->group = $group;
        $this->group_path = \Drupal::service('path_alias.manager')->getAliasByPath('/group/' . $this->groupId);
      }
    }

  }

  /**
   * Retrieves the modecode associated with a given person ID.
   *
   * @param int $person_id
   *
   * @return mixed|null
   * @throws \Drupal\views\Exception\ViewRenderElementException
   */
  protected function getModecodeByPersonId(int $person_id) {
    $modecode = NULL;
    $view = Views::getView('aris_solr_data');
    $view->setArguments([$person_id]);
    $view_build = $view->buildRenderable('person_location_modecode_block');
    View::preRenderViewElement($view_build);
    if (!empty($view->result)) {
      $fields = $view->field;
      $modecode = $fields['people_modecode']->getValue($view->result[0])[0];
    }
    return $modecode;
  }

  /**
   * Retrieves the modecode associated with a given project ID.
   *
   * @param int $project_id
   *   The ID of the project for which to retrieve the modecode.
   *
   * @return mixed
   *   The modecode associated with the project, or NULL if not found.
   */
  protected function getModecodeByProjectId(int $project_id) {
    $modecode = NULL;
    $view = Views::getView('aris_solr_data');
    $view->setArguments([$project_id]);
    $view_build = $view->buildRenderable('project_details_block');
    View::preRenderViewElement($view_build);
    if (!empty($view->result)) {
      $fields = $view->field;
      $modecode = $fields['prj_modecode']->getValue($view->result[0])[0];
    }
    return $modecode;
  }

  /**
   * Retrieves the modecode associated with the given publication ID.
   *
   * This method fetches a specific publication's modecode by rendering a view
   * and extracting the required information from the result.
   *
   * @param int $pub_id The ID of the publication for which the modecode needs to be fetched.
   *
   * @return string|null The modecode corresponding to the publication ID, or null if not found.
   */
  protected function getModecodeByPubId(int $pub_id) {
    $modecode = NULL;
    $view = Views::getView('aris_solr_data');
    $view->setArguments([$pub_id]);
    $view_build = $view->buildRenderable('pub_details_block');
    View::preRenderViewElement($view_build);
    if (!empty($view->result)) {
      $fields = $view->field;
      $modecode = $fields['pub_modecode']->getValue($view->result[0])[0];
    }
    return $modecode;
  }

}
