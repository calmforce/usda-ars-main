<?php

namespace Drupal\usda_aris_public_data;

use Drupal\views\Views;
use Drupal\views\Element\View;

/**
 * Builds Pubs block for given Person Profile Node.
 */
class PersonProfilePubsBlockBuilder {

  /**
   * {@inheritdoc}
   */
  public function buildPubsBlock($person_id) {

    $view = Views::getView('aris_solr_data');
    if (empty($view)) {
      return [];
    }
    // Set the argument.
    $view->setArguments([$person_id]);
    $view_build = $view->buildRenderable('person_pubs_block');
    // Render the View.
    $list = View::preRenderViewElement($view_build);

    if (empty($view->result)) {
      return [];
    }

    $build['wrapper'] = [
      '#type' => 'container',
      '#prefix' => '<div id="person-profile-pubs-block-container">',
      '#suffix' => '</div>',
      '#attributes' => [
        'class' => [
          'person-profile-pubs-block-container',
          'container',
        ],
      ],
      '#cache' => [
        'max-age' => 0,
      ],
    ];

    $build['wrapper']['pubs_list'] = $list;

    return $build;
  }

}
