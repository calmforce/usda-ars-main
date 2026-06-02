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
      '#markup' => $this->querySoftwareDownloads(),
    ];

    return $build;
  }

  public function querySoftwareDownloads() {    
    $submission_storage = \Drupal::entityTypeManager()->getStorage('webform_submission');
    $query = $submission_storage->getQuery()
      ->condition('webform_id', 'download_form') // Filter by your specific webform machine name
      ->accessCheck(FALSE); // Crucial for cron tasks or background processes to avoid empty results
    $sids = $query->execute();

    if (!empty($sids)) {
      $submissions = $submission_storage->loadMultiple($sids);
      /** @var Drupal\webform\Entity\WebformSubmission $submissions */

      foreach ($submissions as $submission) {
        // Get all custom field values as an associative array.
        $data = $submission->getData();
        // dump($data);
        // $email = $data['email_address'];
        // dump($media_id);

        if (is_numeric($data['media_id'])) {
          $media_id = $data['media_id'];
          $media_item = \Drupal::entityTypeManager()->getStorage('media')->load($media_id);
          /** @var Drupal\media\Entity\Media $media_item */
          $owner_id = $media_item->getOwnerId();

          if ($owner_id == \Drupal::currentUser()->id()) {
            $downloads[$submission->id()] = ['media_item' => $media_item, 'submission' => $data];
          }
        }
      }
//      dump($downloads);
    }
    

    return ''; // $downloads;
  }

}
