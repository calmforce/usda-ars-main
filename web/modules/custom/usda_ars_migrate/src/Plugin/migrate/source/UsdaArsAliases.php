<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\source;

use Drupal\node\Plugin\migrate\source\d7\Node;
use Drupal\migrate\Row;
use Drupal\usda_ars_migrate\Plugin\migrate\source\UsdaArsSource;

/**
 * Source plugin for Migrate Aliases.
 *
 * @MigrateSource(
 *   id = "usda_migrate_aliases",
 *   source_module = "node"
 * )
 */
class UsdaArsAliases extends UsdaArsSource {

  /**
   * {@inheritdoc}
   */
  public function query() {

    $query = $this->select('cmsContent', 'c');
    $query->innerJoin('cmsContentType', 'ct', 'c.contentType = ct.nodeId');
    $query->innerJoin('umbracoNode', 'n', 'n.id = c.nodeId');
    $query->innerJoin('cmsDocument', 'd', 'd.nodeId = c.nodeId');
    $query->innerJoin('RecordUrls', 'u', 'u.UmbracoNodeId = c.nodeId');
    // Add the parent tables.
    $query->innerJoin('umbracoNode', 'pn', 'pn.id = n.parentID');
    $query->innerJoin('cmsContent', 'pc', 'pn.id = pc.nodeId');
    $query->innerJoin('cmsContentType', 'pct', 'pct.nodeId = pc.contentType');
    $query->innerJoin('cmsDocument', 'pd', 'pd.nodeId = pc.nodeId');

    $query->addField('c', 'nodeId', 'nodeId');
    $query->addField('ct', 'alias', 'nodeType');
    $query->addField('u', 'Url', 'nodeAlias');
    $query->condition('ct.alias', ['ARSLocations', 'Area', 'City', 'ResearchUnit', 'Subsite', 'NationalProgramMain', 'NationalProgramGroup', 'NationalProgram', 'NPProgramInputs',
                                   'NPProgramPlanning', 'NPProgramReports', 'PersonSite', 'NewsArticle', 'SiteStandardWebpage', 'StandardWebpage', 'Standardcolumnedwebpage', 'SoftwareItem', 'Research', 'NewsHome'], 'IN');
    $query->condition('d.published', 1);
    // Parent has to be published as well.
    $query->condition('pd.published', 1);
    $query->condition('c.nodeId', [249016, 244562, 238124, 190221, 190226], 'NOT IN');
    $query->condition('u.Url', '%/oc/images/photos/%', 'NOT LIKE');
    $query->condition('u.Url', '#', '<>');
    $query->isNotNull('u.Url');
    $query->orderBy('n.level', 'ASC');

    return $query;
  }

  /**
   * {@inheritdoc}
   */
  public function fields() {
    $fields = [
      'nodeId' => $this->t('Node ID'),
      'nodeAlias' => $this->t('Node Url'),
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

}
