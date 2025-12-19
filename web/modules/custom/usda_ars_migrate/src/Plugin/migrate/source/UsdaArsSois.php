<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\source;
use Drupal\Core\Database\Query\Condition;
use Drupal\migrate\Annotation\MigrateSource;
use Drupal\migrate\Row;

/**
 * Defines Subjects of Investigation source plugin.
 *
 * @MigrateSource(
 *   id = "usda_ars_sois",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsSois extends UsdaArsSource {

    /**
     * {@inheritdoc}
     */
    public function query() {
        $query = $this->select('REF_SOI_METADATA', 'soi');
        $query->fields('soi');
        return $query;
    }

    /**
     * {@inheritdoc}
     */
    public function fields() {
        $fields = [
            'id' => $this->t('SOI Code'),
        ];
        return $fields;
    }

    /**
     * {@inheritdoc}
     */
    public function getIds() {
        return [
            'SOI_CODE' => [
                'type' => 'integer',
                'alias' => 'soi',
            ],
        ];
    }

    /**
     * {@inheritdoc}
     */
    public function entityTypeId() {
        return 'taxonomy_term';
    }

}
