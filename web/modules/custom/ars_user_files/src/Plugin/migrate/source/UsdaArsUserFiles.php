<?php

namespace Drupal\ars_user_files\Plugin\migrate\source;

use Drupal\Core\Database\Query\Condition;
use Drupal\migrate\Annotation\MigrateSource;
use Drupal\migrate\Plugin\migrate\source\SqlBase;
use Drupal\migrate\Row;

/**
 * Defines UsdaArsUserFiles source plugin.
 *
 * This annotation tells Drupal that the name of the MigrateSource plugin
 * implemented by this class is "ars_user_files". This is the name
 * that the migration configuration references with the source "plugin" key.
 *
 * @MigrateSource(
 *   id = "ars_user_files",
 *   source_module = "ars_user_files"
 * )
 */
class UsdaArsUserFiles extends SqlBase {

  /**
   * {@inheritdoc}
   */
  public function query() {

    $query = $this->select('cmsPropertyData', 'pd');
    $query->innerJoin('cmsDocument', 'doc', 'doc.nodeId = pd.contentNodeId AND doc.versionId = pd.versionId');
    $query->innerJoin('cmsContent', 'c', 'c.nodeId = pd.contentNodeId');
    $query->innerJoin('cmsContentType', 'ct', 'c.contentType = ct.nodeId');
    $query->leftJoin('RecordUrls', 'u', 'u.UmbracoNodeId = c.nodeId');
    $query->addField('pd','propertytypeid', 'tid');
    $query->addField('c','nodeId', 'nodeId');
    $query->addField('ct','alias', 'content_type');
    $query->addField('pd','dataNtext', 'bodyText');
    $query->addField('u','Url', 'url');
    $query->condition('doc.published', 1);
    $query->condition('ct.alias', ['Subsite', 'NationalProgramMain', 'NationalProgramGroup', 'NationalProgram', 'NationalProgramsPage',
      'PersonSite', 'NewsArticle', 'SiteStandardWebpage', 'StandardWebpage', 'Standardcolumnedwebpage',
      'NPProgramInputs', 'NPProgramPlanning', 'NPProgramReports', 'SoftwareItem', 'Area', 'City', 'ResearchUnit'], 'IN');
    $query->condition('c.nodeId', [239727, 239729, 239725, 239723, 239731, 241470, 249016, 244562], 'NOT IN');
    $query->condition('pd.propertytypeid', 52, '!=');
    $or_condition = new Condition('OR');
    $or_condition->condition('u.Url', '%/oc/images/photos/%', 'NOT LIKE');
    $or_condition->isNull('u.Url');
    $query->condition($or_condition);
    $query->condition('pd.dataNtext', '%/ARSUserFiles/%', 'LIKE');
    $query->orderBy('c.nodeId', 'DESC');

    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function getIds() {
    return [
      'fid' => [
        'type' => 'string',
        'alias' => 'fid',
      ],
    ];
  }

  /**
   * {@inheritdoc}
   */
  public function fields() {
    $fields = [
      'fid' => $this->t('File ID'),
      'nodeId' => $this->t('Node ID'),
      'filepath' => $this->t('File Path'),
    ];
    return $fields;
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
      if (empty($row['bodyText'])) {
        continue;
      }
      $fileItems = $this->extractFileNameAndPath($row['nodeId'], $row['bodyText']);
      foreach ($fileItems as $index => $fileItem) {
        $new_row = $row;
        $new_row['nodeId'] = $row['nodeId'];
        $new_row['fid'] = $row['nodeId'] . ':' . $row['tid'] . ':' . $index;
        $new_row['filepath'] = $fileItem['filepath'];
        $new_row['filename'] = $fileItem['filename'];
        if ($fileItem['ext']) {
          $new_row['ext'] = $fileItem['ext'];
        }
        $new_row['uri'] = $fileItem['uri'];
        yield ($new_row);
      }
    }
  }

  /**
   * Extracts the file names and paths from HTML.
   *
   * @param string $bodyText
   *  The body HTML.
   *
   * @return array
   *    The decoded Video Properties or NULL.
   */
  protected function extractFileNameAndPath($nodeId, $bodyText): array {

    $hash_and_q = [223057,209804,203300,203299,193528,192913,192121];

    $matches = $properties = [];
    // Double quote enclosing.
    if (!in_array($nodeId, $hash_and_q)) {
      $matches_num = preg_match_all('/("|www.ars.usda.gov)(\/ARSUserFiles\/([^?"#}\\\\]*))[\\\\"?#}]/ui', $bodyText, $matches);
    }
    else {
      $matches_num = preg_match_all('/("|www.ars.usda.gov)(\/ARSUserFiles\/([^"}\\\\]*))[\\\\"?#}]/ui', $bodyText, $matches);
    }
    if ($matches_num) {
      $this->processMatches($matches_num, $matches, $properties);
    }
    // Single quote enclosing.
    $matches = [];
    $matches_num = preg_match_all("/(')(\/ARSUserFiles\/([^?'#}\\\\]*))[\\\\'?#}]/ui", $bodyText, $matches);
    if ($matches_num) {
      $this->processMatches($matches_num, $matches, $properties);
    }
    if (empty($properties)) {
      // Taking care of a case when there are no quotes or domain name before
      // /ARSUserFiles and no quotes or ?#}\ at the end of the file name.
      $matches_num = preg_match_all('/(\/ARSUserFiles\/([^?"}\\\\]*))/ui', $bodyText, $matches);
      if ($matches_num) {
        $this->processMatches($matches_num, $matches, $properties, 1);
      }
    }
    return $properties;
  }

  protected function processMatches($matches_num, $matches, &$properties, $offset = 2) {
    // Extract properties.
    $index = count($properties);
    for ($i = 0; $i < $matches_num; $i++) {
      $filepath = strip_tags(trim($matches[$offset][$i]));
      if (stripos($filepath, '</a>') !== FALSE) {
        $filepath = substr($filepath, 0, stripos($filepath, '</a>'));
      }
      elseif(stripos($filepath, '&amp;cb=') !== FALSE) {
        $filepath = substr($filepath, 0, stripos($filepath, '&amp;cb='));
      }
      elseif(stripos($filepath, 'width=') !== FALSE) {
        $filepath = substr($filepath, 0, stripos($filepath, 'width=') - 1);
      }
      $properties[$index]['filepath'] = $filepath;
      $path_parts = explode('/', $filepath);
      $fileName = $path_parts[count($path_parts) - 1];
      $properties[$index]['filename'] = $fileName;
      $dotpos = strrpos($fileName, '.');
      if ($dotpos !== FALSE) {
        $properties[$index]['ext'] = substr($fileName, $dotpos + 1);
      }
      $uri = 'public:/' . $filepath;
      $properties[$index]['uri'] = $uri;
      $index ++;
    }
    return $properties;
  }

}
