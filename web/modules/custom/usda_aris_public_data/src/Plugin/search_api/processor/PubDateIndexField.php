<?php

namespace Drupal\usda_aris_public_data\Plugin\search_api\processor;

use Drupal\search_api\Item\ItemInterface;
use Drupal\search_api\Plugin\search_api\data_type\value\TextValue;
use Drupal\search_api\Plugin\search_api\processor\AggregatedFields;
use Drupal\search_api\Processor\ProcessorProperty;
use Drupal\search_api\SearchApiException;
use Drupal\search_api\Datasource\DatasourceInterface;
use Drupal\search_api\Utility\Utility;
use Drupal\search_api\Plugin\search_api\data_type\DateDataType;

/**
 * Adds Composite Date field to Search API Index.
 *
 * @SearchApiProcessor(
 *   id = "composite_date_field",
 *   label = @Translation("Composite Date Publication field"),
 *   description = @Translation("Adds Composite Date Field to the index, based on Publication Date (if available) or Acceptance Date"),
 *   stages = {
 *     "add_properties" = 0,
 *     "alter_items" = 0,
 *   },
 *   locked = true,
 *   hidden = true,
 * )
 */
class PubDateIndexField extends AggregatedFields {

  /**
   * {@inheritdoc}
   */
  public function getPropertyDefinitions(DatasourceInterface $datasource = NULL) {
    $properties = [];

    if (!$datasource) {
      $definition = [
        'label' => $this->t('Composite Publication Date field'),
        'description' => $this->t('Custom field added to provide Composite Date Field to the index, based on Publication Date (if available) or Acceptance Date.'),
        'type' => 'date',
        'processor_id' => $this->getPluginId(),
        'is_list' => FALSE,
      ];
      $properties['composite_date_field'] = new ProcessorProperty($definition);
    }

    return $properties;
  }

  /**
   * {@inheritdoc}
   * @throws SearchApiException
   */
  public function alterIndexedItems(array &$items) {
    foreach ($items as $item) {
      $this->addFieldValues($item);
    }
  }

  /**
   * {@inheritdoc}
   * @throws \Drupal\search_api\SearchApiException
   */
  public function addFieldValues(ItemInterface $item) {
    if ($item->getDatasourceId() != 'aris:aris_pubs') {
      return;
    }

    $composite_date_fields = $this->getFieldsHelper()
      ->filterForPropertyPath($item->getFields(), NULL, 'composite_date_field');
    if (empty($composite_date_fields)) {
      return;
    }
    // Assumption: we have only one such field in the item in this index.
    $composite_date_field = reset($composite_date_fields);
    if (!empty($composite_date_field->getValues())) {
      return;
    }
    $required_properties_by_datasource = [
      NULL => [],
      $item->getDatasourceId() => [
        'pub_publication_date' => 'aris:aris_pubs/pub_publication_date',
        'pub_acceptance_date' => 'aris:aris_pubs/pub_acceptance_date'
        ],
    ];

    $property_values = $this->getFieldsHelper()
      ->extractItemValues([$item], $required_properties_by_datasource, FALSE)[0];

    if (!empty($property_values['aris:aris_pubs/pub_publication_date'])) {
      $prop_value = $property_values['aris:aris_pubs/pub_publication_date'][0];
    }
    else {
      $prop_value = $property_values['aris:aris_pubs/pub_acceptance_date'][0];
    }
      // Do not use setValues(), since that doesn't preprocess the values
      // according to their data type.
      $composite_date_field->addValue($prop_value);
    }

}
