<?php

namespace Drupal\usda_aris_public_data\Plugin\Block;

use Drupal\Core\Block\Annotation\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Url;
use Drupal\views\Element\View;
use Drupal\views\Views;

/**
 * Provides 'USDA ARS Project Related National Programs List' block.
 *
 * @Block(
 *   id = "usda_aris_related_nat_programs_block",
 *   admin_label = @Translation("USDA ARS Project Related National Programs List"),
 *   category = @Translation("USDA ARS Blocks")
 * )
 */
class ArisRelatedNatProgramsBlock extends BlockBase {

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
    $view_build = $view->buildRenderable('related_nat_programs_block');
    View::preRenderViewElement($view_build);
    if (!empty($view->result)) {
      $fields = $view->field;
      $related_nat_programs = $fields['prj_nat_programs_names']->getValue($view->result[0]);
      if (!empty($related_nat_programs)) {
        $build['wrapper']['programs_list'] = [
          '#type' => 'html_tag',
          '#tag' => 'ul',
          '#attributes' => [
            'class' => 'project-nat-programs-list',
          ],
        ];
        //
        foreach ($related_nat_programs as $index => $program) {
          $build['wrapper']['programs_list'][$index]['li'] = [
            '#type' => 'html_tag',
            '#tag' => 'li',
            '#options' => ['attributes' => ['class' => 'project-nat-program-li']],
          ];
          $matches = [];
          $found = preg_match('/\((\d+)\)/ui', $program, $matches);
          if (!empty($found)) {
            $nat_program_code = $matches[1];

            $gids = \Drupal::entityQuery('group')
              ->accessCheck(FALSE)
              ->condition('field_np_code', $nat_program_code)
              ->execute();
            $build['wrapper']['programs_list'][$index]['li']['link'] = [
              '#type' => 'link',
              '#url' => Url::fromUserInput('/group/' . array_values($gids)[0]),
              '#title' => $program,
              '#options' => ['attributes' => ['class' => 'project-nat-program-link', 'target' => '_blank']],
            ];
          }
        }
      }
    }
    return $build;
  }

}
