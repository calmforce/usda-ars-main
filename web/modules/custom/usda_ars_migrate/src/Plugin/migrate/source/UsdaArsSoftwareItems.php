<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\source;

use Drupal\migrate\Annotation\MigrateSource;
use Drupal\migrate\Row;
use Drupal\usda_ars_migrate\Plugin\migrate\source\UsdaArsSource;

/**
 * Source plugin for Software Files.
 *
 * @MigrateSource(
 *   id = "usda_ars_software_items",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsSoftwareItems extends UsdaArsSource {

  /**
   * {@inheritdoc}
   */
  public function query() {

    $query = $this->select('SoftwareQuery', 'sq');
    $query->innerJoin('umbracoNode', 'n', 'sq.SoftwareNodeID =  n.id');
    $query->innerJoin('cmsDocument', 'd', 'd.nodeId = n.id');
    // Add the location tables.
    $query->leftJoin('cmsContent', 'lc', 'sq.labNodeId = lc.nodeId');
    $query->leftJoin('cmsContentType', 'lct', 'lct.nodeId = lc.contentType');
    // Add the parent table.
    $query->innerJoin('cmsDocument', 'pd', 'pd.nodeId = n.parentID');
    // Fields.
    $query->addField('sq', 'SoftwareNodeID', 'nodeId');
    $query->addField('sq', 'SoftwareNodeName', 'nodeName');
    $query->addField('sq', 'Recipients', 'Recipients');
    $query->addField('sq', 'ShortBlurb', 'short_blurb');
    $query->addField('sq', 'Information', 'body');
    $query->addField('sq', 'FileDownloads', 'FileDownloads');
    $query->addField('n', 'createDate', 'createDate');
    $query->addField('d', 'updateDate', 'updateDate');
    $query->condition('d.published', 1);
    // Parent has to be published as well.
    $query->condition('pd.published', 1);
    // No closed units.
    $query->condition('lct.alias', 'ResearchUnitClosed', '!=');
    $query->orderBy('n.id', 'DESC');
    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function fields() {
    $fields = [
      'nodeId' => $this->t('Node ID'),
      'createDate' => $this->t('Date Created'),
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
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function prepareRow(Row $row) {
    // The source properties can be added or modified in prepareRow().
    if (!$row->getIdMap() || $row->needsUpdate() || $this->aboveHighwater($row) || $this->rowChanged($row)) {
      $created = $row->getSourceProperty('createDate');
      $row->setSourceProperty('created', strtotime($created));
      $changed = $row->getSourceProperty('updateDate');
      $row->setSourceProperty('changed', strtotime($changed));
      $fileUuids = $this->getFileUuids($row->getSourceProperty('FileDownloads'));
      $row->setSourceProperty('fileUuids', $fileUuids);
      $Recipients = $row->getSourceProperty('Recipients');
      $rec_array = explode(',', $Recipients);
      $recipients = [];
      foreach ($rec_array as $recipient) {
        $recipients[] = trim($recipient);
      }
      $row->setSourceProperty('Recipients', $recipients);
    }
    return parent::prepareRow($row);
  }

  /**
   * Gets File UUIDs.
   *
   * @param string $json_content
   *   The Json string.
   *
   * @return array|null
   *   The decoded Video Properties or NULL.
   */
  private function getFileUuids(string $json_content) {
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
          $properties[$index] = $fileItem['id'];
          $index ++;
        }
      }
    }
    return $properties;
  }
}
