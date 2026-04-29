<?php

namespace Drupal\usda_ars_common;

use Drupal\Core\Breadcrumb\Breadcrumb;
use Drupal\Core\Cache\CacheableMetadata;
use Drupal\Core\Link;
use Drupal\Core\Routing\RouteMatch;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Url;
use Drupal\usda_ars_groups\ArsGroupBlockTrait;
use Drupal\Core\Access\AccessManagerInterface;
use Drupal\Core\Breadcrumb\BreadcrumbBuilderInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Controller\TitleResolverInterface;
use Drupal\Core\Entity\EntityRepositoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Language\LanguageManagerInterface;
use Drupal\Core\Logger\LoggerChannelFactoryInterface;
use Drupal\Core\Menu\MenuLinkManager;
use Drupal\Core\Messenger\MessengerInterface;
use Drupal\Core\Path\CurrentPathStack;
use Drupal\Core\Path\PathMatcherInterface;
use Drupal\Core\PathProcessor\InboundPathProcessorInterface;
use Drupal\Core\Routing\RequestContext;
use Drupal\Core\Session\AccountInterface;
use Drupal\easy_breadcrumb\EasyBreadcrumbBuilder;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Routing\Matcher\RequestMatcherInterface;
use function Symfony\Component\DependencyInjection\Loader\Configurator\param;

class ArsBreadcrumbBuilder extends EasyBreadcrumbBuilder implements BreadcrumbBuilderInterface {

  use ArsGroupBlockTrait;

  /**
   * Constructs the EasyBreadcrumbBuilder.
   *
   * @param \Drupal\Core\Routing\RequestContext $context
   *   The router request context.
   * @param \Drupal\Core\Access\AccessManagerInterface $access_manager
   *   The access manager service.
   * @param \Symfony\Component\Routing\Matcher\RequestMatcherInterface $router
   *   The dynamic router service.
   * @param \Symfony\Component\HttpFoundation\RequestStack $request_stack
   *   The request stack service.
   * @param \Drupal\Core\PathProcessor\InboundPathProcessorInterface $path_processor
   *   The inbound path processor.
   * @param \Drupal\Core\Config\ConfigFactoryInterface $config_factory
   *   The config factory service.
   * @param \Drupal\Core\Controller\TitleResolverInterface $title_resolver
   *   The title resolver service.
   * @param \Drupal\Core\Session\AccountInterface $current_user
   *   The current user object.
   * @param \Drupal\Core\Path\CurrentPathStack $current_path
   *   The current path.
   * @param \Drupal\Core\Menu\MenuLinkManager $menu_link_manager
   *   The menu link manager.
   * @param \Drupal\Core\Language\LanguageManagerInterface $language_manager
   *   The language manager service.
   * @param \Drupal\Core\Entity\EntityTypeManagerInterface $entity_type_manager
   *   The entity type manager.
   * @param \Drupal\Core\Entity\EntityRepositoryInterface $entity_repository
   *   The entity repository.
   * @param \Drupal\Core\Logger\LoggerChannelFactoryInterface $logger
   *   The logger service.
   * @param \Drupal\Core\Messenger\MessengerInterface $messenger
   *   The messenger service.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   The module handler.
   * @param \Drupal\Core\Path\PathMatcherInterface $path_matcher
   *   The path matcher.
   */
  public function __construct(RequestContext $context, AccessManagerInterface $access_manager, RequestMatcherInterface $router, RequestStack $request_stack, InboundPathProcessorInterface $path_processor, ConfigFactoryInterface $config_factory, TitleResolverInterface $title_resolver, AccountInterface $current_user, CurrentPathStack $current_path, MenuLinkManager $menu_link_manager, LanguageManagerInterface $language_manager, EntityTypeManagerInterface $entity_type_manager, EntityRepositoryInterface $entity_repository, LoggerChannelFactoryInterface $logger, MessengerInterface $messenger, ModuleHandlerInterface $module_handler, PathMatcherInterface $path_matcher) {

    parent::__construct($context, $access_manager, $router, $request_stack, $path_processor, $config_factory, $title_resolver, $current_user, $current_path, $menu_link_manager, $language_manager, $entity_type_manager, $entity_repository, $logger, $messenger, $module_handler, $path_matcher);
    // Calling ArsGroupBlockTrait function.
    $this->setGroupFromRoute();

  }

  /**
   * {@inheritdoc}
   */
  public function build(RouteMatchInterface $route_match) {

    $route_name = $route_match->getRouteName();
    if ($route_name == 'entity.node.canonical') {
      $node = $route_match->getParameter('node');
      if (in_array($node->bundle(), ['about_us', 'careers', 'collabs', 'news', 'pubs', 'projects', 'software', 'staff'])) {
        $labels = [
          'about_us' => 'About Us',
          'staff' => 'People',
          'careers' => 'Careers',
          'news' => 'News',
          'projects' => 'Projects',
          'pubs' => 'Publications',
          'collabs' => 'Collaborations',
          'software' => 'Software',
          ];
        $page_breadcrumb_label = $labels[$node->bundle()];
      }
      else {
        $page_breadcrumb_label = $node->field_breadcrumb_label->value ?? '';
      }
    }
    elseif (str_contains($route_name, 'page_manager') && !empty($this->group_path)) {
      $path = $this->group_path;
      if (str_contains($route_name, 'projects_search')) {
        $path .= '/research-projects';
        $page_breadcrumb_label = 'Projects Search';
      } elseif (str_contains($route_name, 'search_publication')) {
        $path .= '/publications';
        $page_breadcrumb_label = 'Publications Search';
      } elseif (str_contains($route_name, 'project_details') || str_contains($route_name, 'project_annual_report') || str_contains($route_name, 'project_publications')) {
        $projects_path = $path . '/research-projects';
        $newLinks[] = new Link('Projects', Url::fromUserInput($projects_path));
        $current_path = \Drupal::request()->getPathInfo();
        $path_parts = explode('/', $current_path);
        $project_id = $path_parts[3];
        if (str_contains($route_name, 'project_details')){
          $newLinks[] = Link::createFromRoute('Project ID ' . $project_id, '<none>');
        } elseif (str_contains($route_name, 'project_annual_report') || str_contains($route_name, 'project_publications')) {
          $project_path = implode('/', array_slice($path_parts, 0, 4));
          $newLinks[] = new Link('Project ID ' . $project_id, Url::fromUserInput($project_path));
          if (str_contains($route_name, 'project_annual_report')) {
            $report_year = $path_parts[4];
            $newLinks[] = Link::createFromRoute($report_year. ' Annual Report', '<none>');
          }
          else {
            $newLinks[] = Link::createFromRoute('Project Publications', '<none>');
          }
        }
      } elseif (str_contains($route_name, 'publication_details')) {
        $pubs_path = $path . '/publications';
        $url_obj = Url::fromUserInput($pubs_path);
        $newLinks[] = new Link('Publications', $url_obj);
        $current_path = \Drupal::request()->getPathInfo();
        $path_parts = explode('/', $current_path);
        $pub_id = $path_parts[4];
        $newLinks[] = Link::createFromRoute('Publication ID ' . $pub_id, '<none>');
      } elseif (str_contains($route_name, 'person_details')) {
        $pubs_path = $path . '/people';
        $url_obj = Url::fromUserInput($pubs_path);
        $newLinks[] = new Link('People', $url_obj);
        $current_path = \Drupal::request()->getPathInfo();
        $path_parts = explode('/', $current_path);
        $person_id = $path_parts[3];
        $newLinks[] = Link::createFromRoute('Person Details', '<none>');
      }
      $route_request = $this->getRequestForPath($path, []);
      $route_match = RouteMatch::createFromRequest($route_request);
    }
    $breadcrumb = parent::build($route_match);

    $links = $breadcrumb->getLinks();
    // Links cannot be removed from an existing breadcrumb object. Create a new
    // object but carry over the cacheable metadata.
    if (!empty($page_breadcrumb_label)) {
      $links[count($links) - 1]->setText($page_breadcrumb_label);
    }
    if (!empty($newLinks)) {
      $links = array_merge($links, $newLinks);
    }
    $cacheability = CacheableMetadata::createFromObject($breadcrumb);
    $breadcrumb = new Breadcrumb();
    $breadcrumb->setLinks($links);
    $breadcrumb->addCacheableDependency($cacheability);

    return $breadcrumb;
  }

}
