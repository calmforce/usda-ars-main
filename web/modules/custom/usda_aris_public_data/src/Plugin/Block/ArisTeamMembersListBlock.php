<?php

namespace Drupal\usda_aris_public_data\Plugin\Block;

use Drupal\Core\Block\Annotation\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Url;
use Drupal\views\Element\View;
use Drupal\views\Views;

/**
 * Provides 'USDA ARS Project Team Members List' block.
 *
 * @Block(
 *   id = "usda_aris_team_members_list_block",
 *   admin_label = @Translation("USDA ARS Project Team Members List"),
 *   category = @Translation("USDA ARS Blocks")
 * )
 */
class ArisTeamMembersListBlock extends BlockBase {

  /**
   * The project ID.
   *
   * @var int
   */
  protected int $projectId = 0;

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
    // Get Project ID from path.
    $path = \Drupal::request()->getPathInfo();
    if ($path_parts = explode('/', $path)) {
      if ($path_parts[1] == 'research' && $path_parts[2] == 'project' && is_numeric($path_parts[3])) {
        $this->projectId = (int) $path_parts[3];
      }
    }
  }


  /**
   * {@inheritdoc}
   */
  public function build() {

    if (!$this->projectId) {
      return [];
    }
    $build = [];
    $view = Views::getView('aris_solr_data');
    $view->setArguments([$this->projectId]);
    // First - project leader.
    $view_build = $view->buildRenderable('project_leader_block');
    $project_leader = View::preRenderViewElement($view_build);
    if (!empty($project_leader)) {
      $build['wrapper']['project_leader'] = $project_leader;
    }
    // Next: project team.
    // Have to load the view again, otherwise will get cached.
    $view = Views::getView('aris_solr_data');
    $view->setArguments([$this->projectId]);
    $view_build = $view->buildRenderable('project_team_block');
    View::preRenderViewElement($view_build);
    if (!empty($view->result)) {
      $fields = $view->field;
      $team_members = $fields['prj_team_links']->getValue($view->result[0]);
      if (!empty($team_members)) {
        $build['wrapper']['members_list'] = [
          '#type' => 'html_tag',
          '#tag' => 'ul',
          '#attributes' => [
            'class' => 'project-team-members-list',
          ],
        ];
        //
        foreach ($team_members as $index => $member) {
          $build['wrapper']['members_list'][$index]['li'] = [
            '#type' => 'html_tag',
            '#tag' => 'li',
            '#options' => ['attributes' => ['class' => 'project-team-member-li']],
          ];
          $team_member_parts = explode('|', $member);
          $build['wrapper']['members_list'][$index]['li']['link'] = [
            '#type' => 'link',
            '#url' => Url::fromUserInput('/people-locations/person/' . $team_member_parts[1]),
            '#title' => $team_member_parts[0],
            '#options' => ['attributes' => ['class' => 'project-team-member-link', 'target' => '_blank']],
          ];
        }
      }
    }
    return $build;
  }

}
