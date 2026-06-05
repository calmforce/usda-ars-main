<?php

declare(strict_types=1);

namespace Drupal\usda_ars_software_download\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\media\Entity\Media;
use Drupal\user\Entity\User;

/**
 * Returns responses for USDA ARS Software Download routes.
 */
final class SoftwareDownloadReportController extends ControllerBase {

  /**
   * Create a list of software download requests.
   */
  public function querySoftwareDownloadsReport($mid) {
    $media = Media::load($mid);
    /** @var Drupal\media\Entity\Media $media */

    $user = User::load($media->getOwnerId());
    /** @var Drupal\user\Entity\User $user */

    $media_owner = $user->getAccountName();
    $submission_storage = \Drupal::entityTypeManager()->getStorage('webform_submission');
    $query = $submission_storage->getQuery()
      ->condition('webform_id', 'download_form')
      ->sort('created', 'DESC')
      ->pager(10)
      ->accessCheck(FALSE);
    $sids = $query->execute();

    if (!empty($sids)) {
      $header = [];
      $rows = [];
      $submissions = $submission_storage->loadMultiple($sids);
      /** @var Drupal\webform\Entity\WebformSubmission $submissions */

      // Get all webform submission field values as an associative array.
      foreach ($submissions as $submission) {
        $data = $submission->getData();
        if (is_numeric($data['media_id'])) {
          $media_id = $data['media_id'];

          if ($media_id == $mid) {
            $header = array_map('ucfirst', array_keys($data));
            $header['sid'] = 'SID';
            $header['created_date'] = 'Request Created';

            $data['sid'] = $submission->id();
            $data['create_date'] = \Drupal::service('date.formatter')->format($submission->get('created')->value, 'custom', 'Y-m-d H:i:s');
            $rows[] = $data;
          }
        }
      }
    }

    $table['table'] = [
      '#theme' => 'table',
      '#caption' => t(
        'Downloads for @media_name. Owned by @media_owner.', [
          '@media_name' => $media->getName(),
          '@media_owner' => $media_owner,
        ]),
      '#responsive' => TRUE,
      '#header' => $header,
      '#description' => 'test',
      '#rows' => $rows,
      '#attributes' => [
        'class' => [
          'usa-table',
          'usa-table--striped',
        ],
      ],
      '#empty' => t('No submissions found.'),
    ];
    
    $table['pager'] = [
      '#type' => 'pager',
    ];

    return $table;
  }

}
