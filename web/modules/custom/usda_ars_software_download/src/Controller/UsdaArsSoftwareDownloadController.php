<?php

declare(strict_types=1);

namespace Drupal\usda_ars_software_download\Controller;

use Drupal\Core\Controller\ControllerBase;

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
      '#markup' => sprintf('<b>%s</b>', t('Software Download Requests:')),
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
      ->accessCheck(FALSE);
    $sids = $query->execute();

    if (!empty($sids)) {
      $submissions = $submission_storage->loadMultiple($sids);
      /** @var Drupal\webform\Entity\WebformSubmission $submissions */

      foreach ($submissions as $submission) {
        // Get all webform submission field values as an associative array.
        $data = $submission->getData();

        if (is_numeric($data['media_id'])) {
          $media_id = $data['media_id'];
          $media_item = \Drupal::entityTypeManager()->getStorage('media')->load($media_id);
          /** @var Drupal\media\Entity\Media $media_item */
          $owner_id = $media_item->getOwnerId();

          if ($owner_id == \Drupal::currentUser()->id()) {
            unset($data['subject']);
            unset($data['reference']);
            unset($data['purpose']);

            $header = array_keys($data);
            $header['sid'] = 'SID';
            $header['media_name'] = 'Media';
            $header['recipients'] = 'Notification Recipients';
            $header['created_date'] = 'Request Created';
            unset($header['subject']);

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
      '#header' => $header,
      '#rows' => $rows,
      '#attributes' => [
        'class' => ['my-custom-table-class'],
      ],
      '#empty' => t('No data available.'),
    ];

    return $table;
  }

}
