<?php

namespace Drupal\usda_aris_public_data;

use Drupal\migrate\MigrateMessageInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Simple bridge so MigrateExecutable emits progress lines to Drush IO.
 */
class DrushEchoMigrateMessage implements MigrateMessageInterface {

  /**
   * @var \Symfony\Component\Console\Style\SymfonyStyle
   */
  protected SymfonyStyle $io;

  /**
   * Running cumulative counters for the current migration run.
   */
  protected int $cumProcessed = 0;
  protected int $cumCreated = 0;
  protected int $cumUpdated = 0;
  protected int $cumFailed = 0;
  protected int $cumIgnored = 0;

  public function __construct(SymfonyStyle $io) {
    $this->io = $io;
  }

  /**
   * {@inheritdoc}
   */
  public function display($message, $type = 'status') {
    switch ($type) {
      case 'error':
        $this->io->error($message);
        return;

      case 'warning':
        $this->io->warning($message);
        return;
    }
    $text = (string) $message;

    // Try to normalize to cumulative counts if this is a migrate_tools
    // progress line like:
    //   "Processed 50 items (50 created, 0 updated, 0 failed, 0 ignored) - continuing with '...".
    // Some migrate_tools versions emit deltas per feedback interval. We
    // maintain running totals and rewrite the line to show cumulative totals.
    $pattern = '/^Processed\s+(\d+)\s+item(?:s)?\s*\((\d+) created,\s*(\d+) updated,\s*(\d+) failed,\s*(\d+) ignored\)\s*(-\s*.*)?$/i';
    if (preg_match($pattern, $text, $m)) {
      $deltaProcessed = (int) $m[1];
      $deltaCreated = (int) $m[2];
      $deltaUpdated = (int) $m[3];
      $deltaFailed = (int) $m[4];
      $deltaIgnored = (int) $m[5];
      $suffix = isset($m[6]) ? trim($m[6]) : '';

      // Update cumulative totals.
      $this->cumProcessed += $deltaProcessed;
      $this->cumCreated += $deltaCreated;
      $this->cumUpdated += $deltaUpdated;
      $this->cumFailed += $deltaFailed;
      $this->cumIgnored += $deltaIgnored;

      $cumLine = sprintf(
        'Processed %d item%s (%d created, %d updated, %d failed, %d ignored)%s',
        $this->cumProcessed,
        $this->cumProcessed === 1 ? '' : 's',
        $this->cumCreated,
        $this->cumUpdated,
        $this->cumFailed,
        $this->cumIgnored,
        $suffix ? ' ' . $suffix : ''
      );
      $this->io->writeln($cumLine);
      return;
    }

    // Otherwise, just echo the message as-is.
    $this->io->writeln($text);
  }
}
