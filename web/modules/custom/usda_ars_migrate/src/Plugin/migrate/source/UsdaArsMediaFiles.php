<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\source;

use Drupal\migrate\Annotation\MigrateSource;
use Drupal\migrate\Plugin\migrate\source\SqlBase;
use Drupal\migrate\Row;

/**
 * Defines UsdaScientificDiscoveriesMediaFiles source plugin.
 *
 * This annotation tells Drupal that the name of the MigrateSource plugin
 * implemented by this class is "usda_scientific_discoveries_media_files". This is the name
 * that the migration configuration references with the source "plugin" key.
 *
 * @MigrateSource(
 *   id = "usda_ars_media_files",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsMediaFiles extends SqlBase {

  /**
   * {@inheritdoc}
   */
  public function query() {

    $query = $this->select('cmsPropertyData', 'pd');
    $query->innerJoin('cmsPropertyType', 'pt', 'pd.propertytypeid = pt.id');
    $query->innerJoin('cmsDocument', 'doc', 'doc.nodeId = pd.contentNodeId AND doc.versionId = pd.versionId');
    $query->innerJoin('cmsContent', 'c', 'c.nodeId = pd.contentNodeId');
    $query->innerJoin('umbracoNode', 'n', 'pd.contentNodeId =  n.id');
    $query->innerJoin('cmsContentType', 'ct', 'c.contentType = ct.nodeId');
    $query->addField('c','nodeId', 'nodeId');
    $query->addField('ct','alias', 'content_type');
    $query->addField('n','createDate', 'createDate');
    $query->addField('pd','dataNtext', 'bodyText');
    $query->condition('doc.published', 1);
    $query->condition('ct.alias', 'NewsArticle');
    $query->condition('pd.dataNtext', '%src="/ARSUserFiles/%', 'LIKE');
    $query->orderBy('c.nodeId', 'DESC');

    return $query;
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
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function fields() {
    $fields = [
      'nodeId' => $this->t('File ID'),
      'createDate' => $this->t('Date Created'),
    ];
    return $fields;
  }

  /**
   * {@inheritdoc}
   */
  public function prepareRow(Row $row) {

    if (!$row->getIdMap() || $row->needsUpdate() || $this->aboveHighwater($row) || $this->rowChanged($row)) {
      $this->extractFileNameAndPath($row);
      $row->setSourceProperty('createDate', strtotime($row->getSourceProperty('createDate')));
    }
    $result = parent::prepareRow($row);
    return $result;
  }

  /**
   * Extracts the first file name and path from HTML.
   *
   * @param \Drupal\migrate\Row $row
   *  The Migration Row object.
   *
   * @return void
   */
  protected function extractFileNameAndPath(Row $row): void {
    $bodyText = $row->getSourceProperty('bodyText');
    $matches = [];
    $nodeId = $row->getSourceProperty("nodeId");
    $black_list = ['ARSlogo.jpg', 'USDAlogo.jpg', 'newson.gif', 'For-further-reading.gif', 'bottomenu.gif'];
    $matches_num = preg_match_all('/<img.*?src="([^"]*)".*?(?:alt="([^"]*)").*?>/ui', $bodyText, $matches);
    if (!$matches_num) {
      $matches_num = preg_match_all('/<img.*src="(\/ARSUserFiles\/[^"]*)"/ui', $bodyText, $matches);
    }
    if ($matches_num) {
      $found = FALSE;
      for ($i = 0; $i < $matches_num; $i++) {
        $filepath = $matches[1][$i];
        $path_parts = explode('/', $filepath);
        $mediaName = $path_parts[count($path_parts) - 1];
        if (!in_array($mediaName, $black_list)) {
          $row->setSourceProperty('mediaName', $mediaName);
          $row->setSourceProperty('filepath', $filepath);
          if (!empty($matches[2][$i])) {
            $row->setSourceProperty('alt_text', $matches[2][$i]);
          }
          else {
            $row->setSourceProperty('alt_text', $mediaName);
          }
          $found = TRUE;
          break;
        }
      }
      if (!$found) {
        $filepath = $matches[1][0];
        $path_parts = explode('/', $filepath);
        $mediaName = $path_parts[count($path_parts) - 1];
        $row->setSourceProperty('mediaName', $mediaName);
        $row->setSourceProperty('filepath', $filepath);
        if (!empty($matches[2][0])) {
          $row->setSourceProperty('alt_text', $matches[2][$i]);
        }
      }
    }

  }

}
