<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\source;

use Drupal\migrate\Annotation\MigrateSource;
use Drupal\migrate\Row;

/**
 * Defines UsdaArsOldUrlRedirects migrate source plugin.
 *
 * This annotation tells Drupal that the name of the MigrateSource plugin
 * implemented by this class is "usda_ars_old_url_redirects". This is the name
 * that the migration configuration references with the source "plugin" key.
 *
 * @MigrateSource(
 *   id = "usda_ars_old_url_redirects",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsOldUrlRedirects extends UsdaArsSource {

  /**
   * {@inheritdoc}
   */
  public function query() {

    $query = $this->select('cmsPropertyData', 'pd');
    $query->innerJoin('cmsDocument', 'doc', 'doc.nodeId = pd.contentNodeId AND doc.versionId = pd.versionId');
    $query->innerJoin('cmsPropertyType', 'pt', 'pd.propertytypeid = pt.id');
    $query->innerJoin('cmsContent', 'c', 'c.nodeId = pd.contentNodeId');
    $query->innerJoin('cmsContentType', 'ct', 'c.contentType = ct.nodeId');
    $query->addField('pd', 'contentNodeId', 'nodeId');
    $query->addField('pd', 'dataNtext', 'oldUrls');

    $query->condition('doc.published', 1);
    $query->condition('pt.Alias', 'oldUrl');
    $query->condition('ct.alias', ['Subsite', 'NationalProgramMain', 'NationalProgramGroup', 'NationalProgram', 'NationalProgramsPage',
      'PersonSite', 'NewsArticle', 'SiteStandardWebpage', 'StandardWebpage', 'Standardcolumnedwebpage',
      'NPProgramInputs', 'NPProgramPlanning', 'NPProgramReports', 'SoftwareItem', 'Area', 'City', 'ResearchUnit', 'Research', 'NewsHome'], 'IN');
    $query->isNotNull('pd.dataNtext');
    $query->orderBy('c.nodeId', 'DESC');
    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function fields() {
    $fields = [
      'nodeId' => $this->t('Node ID'),
      'oldUrls' => $this->t('Old Urls'),
    ];
    return $fields;
  }

  /**
   * {@inheritdoc}
   */
  public function getIds() {
    return [
      'nodeId' => [
        'type' => 'integer',
        'alias' => 'nid',
      ],
      'oldUrl' => [
        'type' => 'string',
        'alias' => 'oldUrl',
      ],
    ];
  }

  /**
   * {@inheritdoc}
   * @throws \Drupal\migrate\MigrateException
   */
  public function initializeIterator() {
    $it = parent::initializeIterator();
    return $this->getYield($it);
  }

  /**
   * {@inheritdoc}
   * Gets the source rows count using Iterator.
   */
  protected function doCount() {
    return iterator_count($this->initializeIterator());
  }

  /**
   * Prepares one row per ncVideoMediaItem JSON row in the source SQL row.
   *
   * @param \Iterator $it
   *   The source Iterator object.
   *
   * @codingStandardsIgnoreStart
   *
   * @return \Generator
   *   A new row, one for each 'image with link' row in the source JSON data.
   *
   * @codingStandardsIgnoreEnd
   */
  public function getYield($it) {
    foreach ($it as $row) {
      $row['oldUrls'] = trim($row['oldUrls'], "/ \r\t\v\0");
      if (empty($row['oldUrls'])) {
        continue;
      }
      $oldUrls = $this->getOldUrls($row['oldUrls']);
      foreach ($oldUrls as $index => $oldUrl) {
        $new_row = $row;
        $new_row['redirect'] = 'internal:/node/' . $row['nodeId'];
        $new_row['oldUrl'] = $oldUrl;
        if (strpos($oldUrl, '?') !== FALSE) {
          list($path, $query) = explode('?', $oldUrl);
          $queries = explode('&', $query);
          $query = [];
          foreach ($queries as $value) {
            $query_parts = explode('=', $value);
            $query[$query_parts[0]] = $query_parts[1];
          }
          $new_row['source_query'] = $query;
        }
        else {
          $path = $oldUrl;
        }
        $path = trim($path, "/ \n\r\t\v\0");
        if (empty($path)) {
          continue;
        }
        $new_row['source_path'] = $path;
        yield ($new_row);
      }
    }
  }

  /**
   * Gets File Properties.
   *
   * @param string $json_content
   *   The Json string.
   *
   * @return array|null
   *   The decoded Video Properties or NULL.
   */
  private function getOldUrls(string $oldUrls) {

    if (strpos($oldUrls, ',') !== FALSE) {
      $source_paths = explode(',', $oldUrls);
    }
    elseif (strpos($oldUrls, ' ') !== FALSE) {
      $source_paths = explode(' ', $oldUrls);
    }
    elseif (strpos($oldUrls, "\n") !== FALSE) {
      $source_paths = explode("\n", $oldUrls);
    }
    else {
      return [$oldUrls];
    }
    return $source_paths;
  }

}
