<?php

declare(strict_types=1);

namespace Drupal\analyze\Drush\Commands;

use Drupal\analyze\Command\AnalyzeBatchCommand as BaseCommand;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Makes analyze:batch available to Drush 12 and 13.
 *
 * Drupal 11.4+ runs the parent class through vendor/bin/dr.
 */
#[AsCommand(
  name: 'analyze:batch',
  description: 'Run batch analysis across content.',
  aliases: ['ab'],
)]
final class AnalyzeBatchCommand extends BaseCommand {

  use AutowireTrait;

}
