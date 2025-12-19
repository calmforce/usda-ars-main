<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\source;

use Drupal\migrate\Annotation\MigrateSource;
use Drupal\migrate\Row;
use Drupal\usda_ars_migrate\Plugin\migrate\source\UsdaArsSource;

/**
 * Source plugin for Software Files.
 *
 * @MigrateSource(
 *   id = "usda_ars_software_files",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsSoftwareFiles extends UsdaArsSource {

  /**
   * {@inheritdoc}
   */
  public function query() {

    $query = $this->select('SoftwareQuery', 'sq');
    $query->innerJoin('umbracoNode', 'n', 'sq.SoftwareNodeID =  n.id');
    $query->addField('sq','SoftwareNodeID', 'nodeId');
    $query->addField('sq','FileDownloads', 'FileDownloads');
    $query->addField('n','createDate', 'createDate');
    $query->orderBy('n.id', 'DESC');
    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function fields() {
    $fields = [
      'nodeId' => $this->t('Node ID'),
      'uuid' => $this->t('File UUID'),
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
      'fileUuid' => [
        'type' => 'string',
        'alias' => 'uuid',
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
      if (empty($row['FileDownloads'])) {
        continue;
      }
      $fileItems = $this->getFileItems($row['FileDownloads']);
      foreach ($fileItems as $index => $fileItem) {
        $new_row = $row;
        if ($index == 0) {
          $new_row['fid'] = $row['nodeId'];
        }
        $new_row['fileUuid'] = $fileItem['fileUuid'];
        $new_row['fileName'] = $fileItem['fileName'];
        $new_row['fileUri'] = $fileItem['fileUri'];
        $new_row['createDate'] = strtotime($row['createDate']);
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
  private function getFileItems(string $json_content) {
    $content_raw = json_decode($json_content, TRUE);
    // If json_decode() has returned NULL, it might be that the data isn't
    // valid utf8 - see http://php.net/manual/en/function.json-decode.php#86997.
    if (is_null($content_raw)) {
      $utf8response = utf8_encode($json_content);
      $content_raw = json_decode($utf8response, TRUE);
    };
    if (empty($content_raw)) {
      return NULL;
    }
    $properties = [];
    // Extract properties.
    if (!empty($fieldsets = $content_raw["fieldsets"])) {
      $index = 0;
      foreach ($fieldsets as  $fileItem) {
        if ($fileItem['disabled'] != 'false' && $fileItem['properties'][0]['value'] !== NULL) {
          $properties[$index]['fileUuid'] = $fileItem['id'];
          $properties[$index]['fileUri'] = trim($fileItem['properties'][0]['value']);
          $path_parts = explode('/', $properties[$index]['fileUri']);
          $fileName = $path_parts[count($path_parts) - 1];
          $properties[$index]['fileName'] = $fileName;
          $index ++;
        }
      }
    }
    return $properties;
  }
}
