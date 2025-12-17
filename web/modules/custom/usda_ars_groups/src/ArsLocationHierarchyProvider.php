<?php

namespace Drupal\usda_ars_groups;

use Drupal\address\Plugin\Field\FieldType\AddressItem;
use Drupal\Core\Link;
use Drupal\Core\Url;
use Drupal\group\Entity\GroupInterface;

/**
 * Helper class for Ars Location Hierarchy.
 */
class ArsLocationHierarchyProvider {

  /**
   * The Group which Info Block we are going to build.
   *
   * @var \Drupal\group\Entity\GroupInterface
   */
protected GroupInterface $group;

  /**
   * The Group parent;
   *
   * @var \Drupal\group\Entity\GroupInterface
   */
protected GroupInterface $group_parent;

  /**
   * The group grandparent.
   *
   * @var \Drupal\group\Entity\GroupInterface
   */
protected GroupInterface $group_grandparent;

  /**
   * The Group Geo Area, could be the same as grandparent (for Center).
   *
   * @var \Drupal\group\Entity\GroupInterface
   */
  protected GroupInterface $group_area;

  /**
   * The location Group Address.
   */
  protected AddressItem $address;

  /**
   * The renderer service.
   *
   * @var \Drupal\Core\Render\RendererInterface
   */
  private mixed $renderer;

  /**
   * @param \Drupal\group\Entity\GroupInterface $group
   *
   * @return bool
   * @throws \Drupal\Component\Plugin\Exception\InvalidPluginDefinitionException
   */
  public function init(GroupInterface $group): bool {

    $entity_type_id = $group->getEntityTypeId();
    $group_type = $group->bundle();
    if (!in_array($entity_type_id, ['group', 'group_type']) || !in_array($group_type,
        ['area', 'rsch_center', 'resrch_unit', 'nat_prog_grp', 'nat_progrm', 'hq_office', 'hq_ofc_div',])) {
      return FALSE;
    }
    $this->group = $group;

    /** @var \Drupal\subgroup\Entity\SubgroupHandlerInterface $handler */
    $handler = \Drupal::entityTypeManager()->getHandler('group', 'subgroup');
    if (in_array($group_type, ['rsch_center', 'resrch_unit'])) {
      /** @var GroupInterface $parent */
      $parent = $handler->getParent($this->group);
      if (!empty($parent) && in_array($parent->bundle(), ['city', 'rsch_center'])) {
        $this->group_parent = $parent;
        /** @var GroupInterface $grandparent */
        $grandparent = $handler->getParent($parent);
        if (!empty($grandparent)) {
          $this->group_grandparent = $grandparent;
          if ($parent->bundle() == 'rsch_center') {
            /** @var GroupInterface $area */
            $area = $handler->getParent($grandparent);
            if (!empty($area)) {
              $this->group_area = $area;
            }
          }
          else {
            $this->group_area = $this->group_grandparent;
          }
        }
      }
    }

    // Set Location Address.
    if (!empty($this->group->field_address[0])) {
      $this->address = $this->group->field_address[0];
    }
    // Set Renderer;
    $this->renderer = \Drupal::service('renderer');

    return TRUE;
 }

  /**
   * Gets Location Name Line that depends on the Group Type.
   *
   * @return string
   * @throws \Exception
   */
  public function getLocationNameLine(): string {
    if (empty($this->group)) {
      return '';
    }
    switch ($this->group->bundle()) {
      case 'resrch_unit':
        // Parent: 'rsch_center', grandparent: 'city'.
        return 'The ' . $this->group->label() . ' is located in ' . $this->getGroupLink($this->group_grandparent) .
          ' and is a part of the ' . $this->getGroupLink($this->group_parent) . ' in the ' . $this->getGroupLink($this->group_area) . '.';
      case 'rsch_center':
        return 'The ' . $this->group->label() . ' is located in ' . $this->getGroupLink($this->group_parent) .
          ' in the ' . $this->getGroupLink($this->group_area) . '.';
      case 'area':
        if (!empty($this->address)) {
          $state = $this->address->getAdministrativeArea();
          $city = $this->address->getLocality();
          return 'The ' . $this->group->label() . ' headquarters office is located in ' . $city . ', ' . $state . '.';
        }
      default:
        return '';
    }

  }

  /**
   * @param \Drupal\group\Entity\GroupInterface $group
   *
   * @return \Drupal\Component\Render\MarkupInterface
   * @throws \Exception
   */
  protected function getGroupLink(GroupInterface $group) {
    $url = Url::fromUri('entity:group/' . $group->id());
    $group_link = Link::fromTextAndUrl($group->label(), $url);
    $group_link = $group_link->toRenderable();
    return $this->renderer->render($group_link);
  }

  /**
   * Get Research Leader/Director.
   *
   * @return string
   */
  public function getLocationLeader(): string {
    if (empty($this->group)) {
      return '';
    }
    $leader = $this->group->field_research_leader->value;
    $leader_title = $this->group->field_leader_title->value;
    return 'The ' . $leader_title . ' is ' . $leader . '.';
  }

  /**
   * Get Location Email.
   *
   * @return string
   */
  public function getEmail(): string {
    if (empty($this->group)) {
      return '';
    }
    $email = $this->group->field_email->value;
    return empty($email) ? '' : $email;
  }

  /**
   * Get Location Address.
   *
   * @return string
   */
  public function getAddress(): string {
    if (empty($this->group)) {
      return '';
    }
    $phone = $this->group->field_phone->value;
    $address_block = empty($phone) ? '' : 'Phone: ' . $phone . '<br>';
    if (!empty($this->address)) {
      $address_line_1 = $this->address->getAddressLine1();
      $address_block .= $address_line_1 . '<br>';
      $address_line_2 = $this->address->getAddressLine2();
      if (!empty($address_line_2)) {
        $address_block .= $address_line_2 . '<br>';
      }
      $address_block .= $this->address->getLocality() . ', ' .
        $this->address->getAdministrativeArea() . ' ' . $this->address->getPostalCode();
    }
    return $address_block;
  }

}
