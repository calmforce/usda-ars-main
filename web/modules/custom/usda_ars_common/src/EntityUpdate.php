<?php

namespace Drupal\usda_ars_common;

use Drupal\Core\Config\ConfigFactory;
use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Drupal\Core\Entity\EntityInterface;

/**
 * Presave functions
 */
class EntityUpdate implements ContainerInjectionInterface {

  /**
   * The configuration factory.
   */
  protected $configuration;

  /**
   * Entity type manager service.
   *
   * @var \Drupal\Core\Entity\EntityTypeManagerInterface
   */
  protected $entityTypeManager;

  /**
   * Constructs a EntityUpdate object.
   *
   * @param \Drupal\Core\Config\ConfigFactory $config_factory
   *   The configuration factory.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   Entity type manager service.
   */
  public function __construct(ConfigFactory $config_factory, EntityTypeManagerInterface $entity_type_manager) {
    $this->configuration = $config_factory;
    $this->entityTypeManager = $entity_type_manager;
  }

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container) {
    return new static(
      $container->get('config.factory'),
      $container->get('entity_type.manager')
    );
  }

  /**
   * Updates News Article Places Modecodes field from the Group references.
   *
   * @param \Drupal\Core\Entity\EntityInterface $entity
   *   The News Article node entity.
   *
   * @return void
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   * @throws \Drupal\Component\Plugin\Exception\PluginNotFoundException
   */
  public function newsArticlePresave(\Drupal\Core\Entity\EntityInterface $entity) {
    if (!empty($entity->field_places->getValue())) {
      $places = $entity->field_places->getValue();
      if (!$entity->isNew() && !empty($entity->field_places_modecodes->getValue())) {
        $prev_places = $entity->original->field_places->getValue();
        if ($places == $prev_places) {
          // No changes, get out.
          return;
        }
      }
      $modecodes = [];
      foreach ($places as $place) {
        $group = $this->entityTypeManager->getStorage('group')->load($place['target_id']);
        if (!empty($group)) {
          $modecode = $group->field_modecode->value;
          if (!empty($modecode)) {
            $modecodes[] = implode('', explode('-', $modecode));
          }
        }
      }
      if (!empty($modecodes)) {
        $entity->set('field_places_modecodes', $modecodes);
      }
    }
  }

}
