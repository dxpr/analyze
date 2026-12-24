<?php

declare(strict_types=1);

namespace Drupal\analyze\Drush\Commands;

use Drupal\analyze\Command\AnalyzeSetupAiCommand as BaseCommand;
use Drupal\Core\DependencyInjection\AutowireTrait;
use Symfony\Component\Console\Attribute\AsCommand;

/**
 * Makes analyze:setup-ai available to Drush 12 and 13.
 *
 * Drupal 11.4+ runs the parent class through vendor/bin/dr.
 */
#[AsCommand(
  name: 'analyze:setup-ai',
  description: '[YAML] Install Analyze AI skill files for Claude Code and other agents.',
  aliases: ['analyze-sa'],
)]
final class AnalyzeSetupAiCommand extends BaseCommand {

  use AutowireTrait;

}
