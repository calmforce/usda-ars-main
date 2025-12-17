<?php

namespace Drupal\usda_ars_migrate\Plugin\migrate\process;

use Drupal\group\Entity\Group;
use Drupal\migrate\Annotation\MigrateProcessPlugin;
use Drupal\migrate\MigrateExecutableInterface;
use Drupal\migrate\ProcessPluginBase;
use Drupal\migrate\Row;

/**
 * Process plugin for Umbraco Node Body HTML Tokens.
 *
 * @MigrateProcessPlugin(
 *   id = "usda_ars_html_body_tokens",
 *   source_module = "usda_ars_migrate"
 * )
 */
class UsdaArsBodyTokens extends ProcessPluginBase {

  /**
   * {@inheritdoc}
   */
  public function transform($value, MigrateExecutableInterface $migrate_executable, Row $row, $destination_property) {
    // Replacing {{HTML-CODE}} token with its value.
    if (stripos($value, '{{HTML-CODE}}') !== FALSE) {
      // There is the token in HTML, replacing it.
      $html_code = $row->getSourceProperty('htmlCode');
      $value = str_ireplace('{{HTML-CODE}}', $html_code, $value);
    }
    // RegEx replacements:
    $value = $this->do_regex_replacements($value);
    // Replacing {{USAJOBS_URLS}} token with its value.
    if (stripos($value, '{{USAJOBS_URLS}}') !== FALSE) {
      // There is the token in HTML, replacing it.
      $usa_job_url = $row->getSourceProperty('usajobUrl');
      if ($usa_job_url) {
        $usa_job_url_link = '<a href = "' . $usa_job_url . '" target = "_blank">' . $usa_job_url . '</a>';
      }
      $value = str_ireplace('{{USAJOBS_URLS}}', $usa_job_url_link, $value);
    }
    // TODO: modify code below if we need embeddable tokens in the middle of HTML.
    $person_id = $row->getSourceProperty('person_id');
    if (stripos($value, '{{PUBLICATIONS}}') !== FALSE) {
      $value = str_ireplace(['{{PUBLICATIONS}}', '{{PROJECTS}}', '{{NEWS}}'], '', $value);
    }

    return $value;
  }

  /**
   * Searches for patterns and makes replacements.
   *
   * @param string $bodyText
   *   The Input.
   *
   * @return string
   *   The Output.
   */
  protected function do_regex_replacements ($bodyText) {
    $count = 0;
    $matches = [];
    $white_list = ['ARSlogo.jpg', 'USDAlogo.jpg', 'newson.gif', 'For-further-reading.gif', 'bottomenu.gif'];
    // First: removing <a> around <img>.
    $bodyText = preg_replace_callback(
'/<a[^>]*?>(<img.*?src="\/ARSUserFiles\/[^>]*?>)<\/a>/ui',
      function ($matches) use ($white_list) {
        foreach ($white_list as $image) {
          if (str_contains($matches[1], $image)) {
            return $matches[0];
          }
        }
        return $matches[1];
      },
      $bodyText, -1, $count);
    // Second: converting ?person-id=<id>, ?SEQ_NO_115=<id> and ?accnNo=<id> links.
    $bodyText = preg_replace([
      '/href="\/people-locations\/person\/?\?person-id=(\d+)"/ui',
      '/\/research\/publications\/publications\.htm\?SEQ_NO_115=(\d+)/ui',
      '/\/research\/project\/\?accnNo=(\d+)/ui',
      '/\/research\/projects\/projects\.htm\?accn_no=(\d+)/ui'
      ],
      [
        'href="/people-locations/person/$1"',
        '/research/publications/publication/$1',
        '/research/project/$1',
        '/research/project/$1'
      ],$bodyText, -1, $count);

    // Third: get rid of {localLink:(\d+)\}.
    $bodyText = preg_replace_callback(
      '/href="\/{localLink:(\d+)}"/ui',
      function ($matches) {
        $entity_id = $matches[1];
        if (Group::load($entity_id)) {
          return 'href="/group/' . $entity_id . '"';
        }
        return 'href="/node/' . $entity_id . '"';
      },
      $bodyText, -1, $count);

    return $bodyText;
  }
}
