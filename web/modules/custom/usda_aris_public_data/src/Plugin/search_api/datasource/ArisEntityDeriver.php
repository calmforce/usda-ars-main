<?php

namespace Drupal\usda_aris_public_data\Plugin\search_api\datasource;

use Drupal\Component\Plugin\Derivative\DeriverBase;
use Drupal\Core\Plugin\Discovery\ContainerDeriverInterface;
use Drupal\Core\StringTranslation\StringTranslationTrait;
use Drupal\migrate_plus\Entity\Migration;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Derives Aris datasource plugin definition for aris entity types.
 *
 * @see \Drupal\migrate_plus\Plugin\MigrationConfigDeriver
 */
class ArisEntityDeriver extends DeriverBase implements ContainerDeriverInterface{

  use StringTranslationTrait;

  /**
   * {@inheritdoc}
   */
  protected $derivatives = NULL;

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container, $base_plugin_id) {
    $deriver = new static();

    /** @var \Drupal\Core\StringTranslation\TranslationInterface $translation */
    $translation = $container->get('string_translation');
    $deriver->setStringTranslation($translation);
    return $deriver;
  }

  /**
   * {@inheritdoc}
   */
  public function getDerivativeDefinitions($base_plugin_definition) {
    if (!isset($this->derivatives)) {
      // Derive a stable set of Search API datasource plugin instances that do
      // not depend on the timing/order of migration entities during config
      // import. These correspond to the custom datasource IDs used by the
      // project: aris:aris_people, aris:aris_projects, aris:aris_pubs,
      // and aris:aris_reports.
      $definitions = [
        'aris_people' => $this->t('USDA ARIS People'),
        'aris_projects' => $this->t('USDA ARIS Projects'),
        'aris_pubs' => $this->t('USDA ARIS Publications'),
        'aris_reports' => $this->t('USDA ARIS Annual Reports'),
      ];

      $plugin_derivatives = [];
      foreach ($definitions as $id => $label) {
        $plugin_derivatives[$id] = [
          'migration_name' => $id,
          'label' => $label,
          'description' => $this->t('Provides USDA ARIS Data items for indexing and searching.'),
        ] + $base_plugin_definition;
      }

      $this->derivatives = $plugin_derivatives;
    }

    return $this->derivatives;
  }

}
