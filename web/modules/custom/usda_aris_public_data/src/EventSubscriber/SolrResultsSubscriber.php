<?php

namespace Drupal\usda_aris_public_data\EventSubscriber;

use Drupal\search_api\Plugin\search_api\data_type\value\TextValue;
use Drupal\search_api_solr\Event\PostExtractResultsEvent;
use Drupal\search_api_solr\Event\SearchApiSolrEvents;
use Drupal\views\Element\View;
use Drupal\views\Exception\ViewRenderElementException;
use Drupal\views\Views;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Drupal\search_api\Item\ItemInterface;

/**
 * Alters Solr search results.
 */
class SolrResultsSubscriber implements EventSubscriberInterface {

  /**
   * {@inheritdoc}
   */
  public static function getSubscribedEvents(): array {
    $events[SearchApiSolrEvents::POST_EXTRACT_RESULTS][] = ['alterSearchResults'];
    return $events;
  }

  /**
   * Alters the search results.
   *
   * @param \Drupal\search_api_solr\Event\PostExtractResultsEvent $event
   *   The search event.
   */
  public function alterSearchResults(PostExtractResultsEvent $event) {
    // Get the search results.
    $result_set = $event->getSearchApiResultSet();
    if (!$result_set->getResultCount()) {
      return;
    }

    $query = $result_set->getQuery();
    $search_id = $query->getSearchId();
    if (!in_array($search_id, [
      'views_block:aris_solr_data__ar_pubs_block',
      'views_block:aris_solr_data__project_details_block',
      'views_block:aris_solr_data__pub_details_block',
      'views_block:aris_solr_data__project_report_block',
      'views_block:aris_solr_data__ar_project_info_block',
      'views_block:aris_solr_data__pub_authors_block',
      ])) {
      return;
    }

    $results = $result_set->getResultItems();
    $date_fields = ['pub_acceptance_date', 'pub_publication_date', 'prj_start_date', 'prj_end_date'];
    // Iterate over the results and modify them as needed.
    foreach ($results as $result) {
      if ($search_id == 'views_block:aris_solr_data__pub_authors_block') {
        $authors_field = $result->getField('pub_authors');
        $authors_value = !empty($authors_field) ? $authors_field->getValues() : NULL;
        if (!empty($authors_value)) {
          $new_values = [];
          foreach ($authors_value as $field_value) {
            $value_arr = explode(':', $field_value);
            $author = is_numeric($value_arr[1]) ? $this->getAuthorLink($value_arr[1]) : $value_arr[1];
            $new_values[$value_arr[0]] = $author;
          }
          ksort($new_values);
          $authors_field->setValues(array_values($new_values));
        }
      }
      // Looking for the date fields.
      foreach ($date_fields as $field) {
        $date_field = $result->getField($field);
        $date_value = !empty($date_field) ? $date_field->getValues()[0] : NULL;
        if (is_numeric($date_value) && $date_value > 0) {
          $date_text_obj = new TextValue(date('m/d/Y', $date_value));
          $date_field->setValues([$date_text_obj]);
        }
      }
      if ($search_id == 'views_block:aris_public_data__ar_project_info_block') {
        // Example: Add a custom field to the result.
        // Get region term ID from path.
        $path = \Drupal::request()->getPathInfo();
        if ($path_parts = explode('/', $path)) {
          if ($path_parts[1] == 'research' && $path_parts[2] == 'project' && is_numeric($path_parts[4])) {
            $result->setExtraData('ar_report_page_year', $path_parts[4] . ' Annual Report');
          }
        }
      }
    }
  }

  /**
   * @throws ViewRenderElementException
   */
  private function getAuthorLink($author_id) {
    $renderer = \Drupal::service('renderer');
    $view = Views::getView('aris_solr_data');
    $view->setArguments([$author_id]);
    $view_build = $view->buildRenderable('person_page_link');
    $author_link = (string) $renderer->renderInIsolation($view_build);
    return empty($view->result) ? NULL : $author_link;
  }

}
