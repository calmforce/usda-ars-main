<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\process;

use Drupal\migrate\Annotation\MigrateProcessPlugin;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\MigrateLookupInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;

/**
 * Cleans up absolute URIs for the ARS domain.
 *
 * @MigrateProcessPlugin(
 *   id = "usda_ars_link_uri_cleanup",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsLinkUriCleanup extends ProcessPluginBase implements ContainerFactoryPluginInterface {

  /**
   * The migrate lookup service.
   *
   * @var \Drupal\migrate\MigrateLookupInterface
   */
  protected $migrateLookup;

  /**
   * Constructs a UsdaArsLinkUriCleanup object.
   *
   * @param array $configuration
   *   A configuration array containing information about the plugin instance.
   * @param string $plugin_id
   *   The plugin_id for the plugin instance.
   * @param mixed $plugin_definition
   *   The plugin implementation definition.
   * @param \Drupal\migrate\MigrateLookupInterface $migrate_lookup
   *   The migrate lookup service.
   */
  public function __construct(array $configuration, $plugin_id, $plugin_definition, MigrateLookupInterface $migrate_lookup) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
    $this->migrateLookup = $migrate_lookup;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition) {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('migrate.lookup')
    );
  }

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
      $value = 'route:<front>';
    }
    elseif (str_starts_with($value, $domain . '/')) {
      $path = substr($value, strlen($domain));
      $value = 'internal:' . $path;
    }
    elseif (str_starts_with($value, $www_domain . '/')) {
      $path = substr($value, strlen($www_domain));
      $value = 'internal:' . $path;
    }

    // Task: If uri is 'internal:/node/<id>', check if it should be a group.
    if (preg_match('/^internal:\/node\/(\d+)$/', $value, $matches)) {
      $node_id = $matches[1];
      try {
        $lookup_result = $this->migrateLookup->lookup('usda_ars_migrate_locations', [$node_id]);
        if ($lookup_result) {
          // If we have a group with that ID - change the 'uri' to 'internal:/group/<group_id>'
          // Note: $lookup_result is an array of arrays.
          $group_id = $lookup_result[0]['id'] ?? $lookup_result[0][0] ?? NULL;
          if ($group_id) {
            return 'internal:/group/' . $group_id;
          }
        }
      }
      catch (\Exception $e) {
        // Fallback to original value if lookup fails.
      }
    }

    return $value;
  }

}
