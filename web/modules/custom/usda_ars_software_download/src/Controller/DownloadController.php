<?php

namespace Drupal\usda_ars_software_download\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\media\Entity\Media;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class DownloadController extends ControllerBase {
  public function download($media_id) {
    $media = Media::load($media_id);
    if (!$media) {
      throw new NotFoundHttpException('Media item not found.');
    }

    // If authenticated, allow access immediately
    if ($this->currentUser()->isAuthenticated()) {
      $has_access = TRUE;
    }
    else {
      // Anonymous must have the cookie
      $cookie_name = 'software_access_' . $media_id;
      $cookies = \Drupal::request()->cookies;
      $has_access = $cookies->has($cookie_name);
    }

    if (!$has_access) {
      throw new AccessDeniedHttpException('You must fill out the form before accessing this file.');
    }

    // Assume field_media_file_path holds the filename, e.g. 'mydoc.pdf'
    if (!$media->hasField('field_media_file_path') || $media->get('field_media_file_path')->isEmpty()) {
      throw new NotFoundHttpException('No file path associated with this media.');
    }

    // Adjust this path to your protected directory
    $file_path = '/var/www/protected_files/' . $media->get('field_media_file_path')->value;

    if (!file_exists($file_path)) {
      throw new NotFoundHttpException('File not accessible.');
    }

    $filename = basename($file_path);
    $response = new StreamedResponse(function() use ($file_path) {
      readfile($file_path);
    });

    $response->headers->set('Content-Type', 'application/octet-stream');
    $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $filename);

    return $response;
  }
}
