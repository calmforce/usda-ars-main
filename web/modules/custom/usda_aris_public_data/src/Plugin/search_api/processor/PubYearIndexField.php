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
 *   id = "pub_year_string_field",
 *   label = @Translation("Publication Year field"),
 *   description = @Translation("Adds Publication Year Field to the index, based on Composite Date field"),
 *   stages = {
 *     "add_properties" = 100,
 *     "alter_items" = 100,
 *   },
 *   locked = true,
 *   hidden = true,
 * )
 */
class PubYearIndexField extends AggregatedFields {

  /**
   * {@inheritdoc}
   */
  public function getPropertyDefinitions(DatasourceInterface $datasource = NULL) {
    $properties = [];

    if (!$datasource) {
      $definition = [
        'label' => $this->t('Publication Year field'),
        'description' => $this->t('Custom field added to provide Publication Year Field to the index, based on Composite Date.'),
        'type' => 'string',
        'processor_id' => $this->getPluginId(),
        'is_list' => FALSE,
      ];
      $properties['pub_year_string_field'] = new ProcessorProperty($definition);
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

    $pub_year_string_fields = $this->getFieldsHelper()
      ->filterForPropertyPath($item->getFields(), NULL, 'pub_year_string_field');
    if (empty($pub_year_string_fields)) {
      return;
    }
    // Assumption: we have only one such field in the item in this index.
    $pub_year_string_field = reset($pub_year_string_fields);
    if (!empty($pub_year_string_field->getValues())) {
      return;
    }
    $required_properties_by_datasource = [
      NULL => ['composite_date_field' => 'composite_date_field'],
    ];

    $property_values = $this->getFieldsHelper()
      ->extractItemValues([$item], $required_properties_by_datasource, FALSE)[0];

    if (!empty($property_values['composite_date_field'])) {
      $prop_value = $property_values['composite_date_field'][0];
      $year = date("Y", $prop_value);
      $text_obj = new TextValue($year);
      // Do not use setValues(), since that doesn't preprocess the values
      // according to their data type.
      $pub_year_string_field->addValue($text_obj);
    }
  }

}
