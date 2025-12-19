<?php

namespace Drupal\usda_aris_public_data\Plugin\Block;

use Drupal\Core\Block\Annotation\Block;
use Drupal\Core\Block\BlockBase;
use Drupal\Core\Url;

/**
 * Provides 'USDA ARS Project Publications Page Link' block.
 *
 * @Block(
 *   id = "usda_aris_project_pubs_link_block",
 *   admin_label = @Translation("USDA ARS Project Publications Page Link"),
 *   category = @Translation("USDA ARS Blocks")
 * )
 */
class ArisProjectPubsLinkBlock extends BlockBase {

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
  public function getCacheMaxAge() {
    return 0;
  }

  /**
   * {@inheritdoc}
   */
  public function build() {

    if (!$this->projectId) {
      return [];
    }

    $build['project_pubs_link'] = [
      '#type' => 'html_tag',
      '#tag' => 'div',
      '#attributes' => [
        'class' => 'project-pubs-link-wrapper',
      ],
      '#cache' => [
        'max-age' => 0,
      ],
      '#create_placeholder' => FALSE,
    ];
    $build['project_pubs_link']['link'] = [
      '#type' => 'link',
      '#url' => Url::fromUserInput("/research/project/$this->projectId/pubs"),
      '#title' => 'Publications',
      '#options' => ['attributes' => ['class' => 'project-pubs-link', 'target' => '_blank']],
    ];
    return $build;
  }

}
