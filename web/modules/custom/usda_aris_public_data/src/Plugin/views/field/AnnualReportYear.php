<?php

namespace Drupal\usda_aris_public_data\Plugin\views\field;

use Drupal\views\Annotation\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;

/**
 * A handler to provide a field that is completely custom by the administrator.
 *
 * @ingroup views_field_handlers
 *
 * @ViewsField("ar_report_page_year")
 */
class AnnualReportYear extends FieldPluginBase {

  /**
   * {@inheritdoc}
   */
  public function usesGroupBy() {
    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function query() {
    // Do nothing -- to override the parent query.
  }

  /**
   * {@inheritdoc}
   */
  public function render(ResultRow $values) {

    /** @var \Drupal\search_api\Item\ItemInterface 1  $item */
    $item = $values->_item;
    $extra_data = $item->getExtraData('ar_report_page_year');

    return !empty($extra_data) ? $extra_data : '';
  }

}
