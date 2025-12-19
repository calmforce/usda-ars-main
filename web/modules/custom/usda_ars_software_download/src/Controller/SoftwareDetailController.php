<?php

namespace Drupal\usda_ars_software_download\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\media\Entity\Media;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class SoftwareDetailController extends ControllerBase {
  public function content($media_id) {
    $media = Media::load($media_id);
    if (!$media) {
      throw new NotFoundHttpException('Media item not found.');
    }

    $media_title = $media->label() ?? 'Untitled Media';
    $description = $media->hasField('field_information') && !$media->get('field_information')->isEmpty()
      ? $media->get('field_information')->value
      : 'No description available';

    // Link to the download route (protected by cookie check and login)
    $download_url = \Drupal\Core\Url::fromRoute('usda_ars_software_download.download', ['media_id' => $media_id], ['absolute' => TRUE])->toString();

    $markup = '<div class="layout-two-column" style="display:flex;">
      <div class="column-left" style="flex:1; margin-right:20px;">
        <h2>' . $media_title . '</h2>
        <p>' . $description . '</p>
      </div>
      <div class="column-right" style="flex:1;">
        <a href="' . $download_url . '">Download File</a>
      </div>
    </div>';

    return [
      '#type' => 'markup',
      '#markup' => $markup,
      '#cache' => [
        'contexts' => ['cookies', 'user.roles:authenticated'],
      ],
    ];
  }
}
