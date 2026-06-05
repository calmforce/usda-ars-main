<?php

declare(strict_types=1);

namespace Drupal\usda_ars_software_download\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\media\Entity\Media;

/**
 * Returns responses for USDA ARS Software Download routes.
 */
final class UsdaArsSoftwareDownloadController extends ControllerBase {

  /**
   * Builds the response.
   */
  public function __invoke(): array {
    $build['content'] = [
      '#type' => 'item',
      '#markup' => sprintf('<h4>%s</h4>', t('Software Download Requests:')),
    ];
    $build['table'] = $this->querySoftwareDownloads();

    return $build;
  }

  /**
   * Create a list of software download requests.
   */
  public function querySoftwareDownloads() {
    $submission_storage = \Drupal::entityTypeManager()->getStorage('webform_submission');
    $query = $submission_storage->getQuery()
      ->condition('webform_id', 'download_form')
      ->sort('created', 'DESC')
      ->pager(10)
      ->accessCheck(FALSE);
    $sids = $query->execute();

    if (!empty($sids)) {
      $submissions = $submission_storage->loadMultiple($sids);
      /** @var Drupal\webform\Entity\WebformSubmission $submissions */
      $header = [];
      $rows = [];

      // Get all webform submission field values as an associative array.
      foreach ($submissions as $submission) {
        $data = $submission->getData();

        if (is_numeric($data['media_id'])) {
          $media_id = $data['media_id'];
          $media_item = Media::load($media_id);
          $owner_id = $media_item->getOwnerId();

          if ($owner_id == \Drupal::currentUser()->id()) {
            $header = array_map('ucfirst', array_keys($data));
            $header['sid'] = 'SID';
            $header['media_name'] = 'Media';
            $header['recipients'] = 'Notification Recipients';
            $header['created_date'] = 'Request Created';

            $data['sid'] = $submission->id();
            $data['media_name'] = $media_item->get('name')->value;
            $data['media_recipient'] = $media_item->get('field_recipients')->value;
            $data['create_date'] = \Drupal::service('date.formatter')->format($submission->get('created')->value, 'custom', 'Y-m-d H:i:s');
            $rows[] = $data;
          }
        }
      }
    }

    $table['table'] = [
      '#theme' => 'table',
      '#caption' => t('Software download requests for software media that is owned by your account.'),
      '#header' => $header,
      '#responsive' => TRUE,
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
