<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\process;

use Drupal\migrate\Annotation\MigrateProcessPlugin;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Cleans up absolute URIs for the ARS domain.
 *
 * @MigrateProcessPlugin(
 *   id = "usda_ars_link_uri_cleanup",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsLinkUriCleanup extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {
    if (empty($value)) {
      return $value;
    }

    // Handle 'https://ars.usda.gov' and its variations.
    $domain = 'https://ars.usda.gov';
    $www_domain = 'https://www.ars.usda.gov';

    if ($value === $domain || $value === $domain . '/' || $value === $www_domain || $value === $www_domain . '/') {
      return 'route:<front>';
    }

    if (str_starts_with($value, $domain . '/')) {
      $path = substr($value, strlen($domain));
      return 'internal:' . $path;
    }

    if (str_starts_with($value, $www_domain . '/')) {
      $path = substr($value, strlen($www_domain));
      return 'internal:' . $path;
    }

    return $value;
  }

}
