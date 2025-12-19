<?php

namespace Drupal\usda_aris_public_data\Plugin\search_api\processor;

use Drupal\Core\Entity\EntityInterface;
use Drupal\search_api\Datasource\DatasourceInterface;
use Drupal\search_api\Item\ItemInterface;
use Drupal\search_api\Processor\ProcessorPluginBase;
use Drupal\search_api\Processor\ProcessorProperty;
use Drupal\search_api\SearchApiException;

/**
 * Adds an ARS document type to the indexed data.
 *
 * @SearchApiProcessor(
 *   id = "ars_doc_type",
 *   label = @Translation("ARS document/entity type"),
 *   description = @Translation("Adds the item's ARS document/entity type to the indexed data."),
 *   stages = {
 *     "add_properties" = 0,
 *   },
 *   locked = true,
 *   hidden = true,
 * )
 */
class ArsIndexedDocTypeField extends ProcessorPluginBase {

  /**
   * {@inheritdoc}
   */
  public function getPropertyDefinitions(DatasourceInterface $datasource = NULL): array {
    $properties = [];

    if (!$datasource) {
      $definition = [
        'label' => $this->t('ARS document/entity type'),
        'description' => $this->t("The indexed item's document/entity type, such as Project, Person, Publication, Research Lab, etc."),
        'type' => 'string',
        'processor_id' => $this->getPluginId(),
      ];
      $properties['ars_doc_type'] = new ProcessorProperty($definition);
    }

    return $properties;
  }

  /**
   * {@inheritdoc}
   */
  public function addFieldValues(ItemInterface $item) {
    switch ($item->getDatasourceId()) {
      case 'aris:aris_projects':
        $entity_type = 'Projects';
        break;
      case 'aris:aris_people':
        $entity_type = 'People';
        break;
      case 'aris:aris_pubs':
        $entity_type = 'Publications';
        break;
      case 'aris:aris_reports':
        $entity_type = 'Project Reports';
        break;
      case 'entity:group':
        $entity_type = 'Research Labs';
        break;
      case 'entity:node':
        try {
          $entity = $item->getOriginalObject()->getValue();
        }
        catch (SearchApiException) {
          return;
        }
        if (!($entity instanceof EntityInterface)) {
          return;
        }
        $node_types = ['page' => 'Content Pages', 'news_article' => 'News Articles', 'p_page' => 'Content Pages', 'article' => 'Articles', 'person' => 'People'];
        $entity_type = $node_types[$entity->bundle()];
        break;
      default:
          return;
    }
    if (!empty($entity_type)) {
      $fields = $item->getFields();
      $fields = $this->getFieldsHelper()
        ->filterForPropertyPath($fields, NULL, 'ars_doc_type');
      foreach ($fields as $field) {
        $field->addValue($entity_type);
      }
    }
  }

}
