<?php

declare(strict_types=1);

namespace Drupal\analyze\Command;

use Drupal\Core\Extension\ModuleExtensionList;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Installs the Analyze AI skill files.
 */
#[AsCommand(
  name: 'analyze:setup-ai',
  description: '[YAML] Install Analyze AI skill files for Claude Code and other agents.',
  aliases: ['analyze-sa'],
)]
class AnalyzeSetupAiCommand extends AnalyzeCommandBase {

  /**
   * Skill files to install, relative to module root.
   *
   * @var array<string>
   */
  private const SKILL_FILES = [
    '.claude/skills/analyze/SKILL.md',
    '.agents/skills/analyze/SKILL.md',
    '.agents/skills/analyze/agents/openai.yaml',
  ];

  /**
   * Constructs an AnalyzeSetupAiCommand object.
   *
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleExtensionList
   *   The module extension list.
   */
  public function __construct(
    #[Autowire(service: 'extension.list.module')]
    protected readonly ModuleExtensionList $moduleExtensionList,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this
      ->addOption('host', NULL, InputOption::VALUE_REQUIRED, 'Target: claude, agents, or all (default: all)', 'all')
      ->addOption('check', NULL, InputOption::VALUE_NONE, 'Check if installed files are up to date (no changes made)')
      ->addUsage('')
      ->addUsage('--check')
      ->addUsage('--host=claude')
      ->addUsage('--host=agents');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $host = (string) $input->getOption('host');

    if (!in_array($host, ['all', 'claude', 'agents'], TRUE)) {
      $output->write($this->error('Invalid --host value. Use: claude, agents, or all'));
      return Command::SUCCESS;
    }

    $modulePath = $this->moduleExtensionList->getPath('analyze');
    $moduleRoot = DRUPAL_ROOT . '/' . $modulePath;
    $projectRoot = $this->getProjectRoot();

    if (!$projectRoot) {
      $output->write($this->error('Could not locate project root (no composer.json found)'));
      return Command::SUCCESS;
    }

    $files = $this->filterFilesByHost($host);

    if ($input->getOption('check')) {
      $output->write($this->checkFiles($moduleRoot, $projectRoot, $files));
      return Command::SUCCESS;
    }

    $output->write($this->installFiles($moduleRoot, $projectRoot, $files));
    return Command::SUCCESS;
  }

  /**
   * Filter skill files by host target.
   *
   * @param string $host
   *   The host target: claude, agents, or all.
   *
   * @return array<string>
   *   Filtered list of relative file paths.
   */
  private function filterFilesByHost(string $host): array {
    if ($host === 'all') {
      return self::SKILL_FILES;
    }

    $prefix = $host === 'claude' ? '.claude/' : '.agents/';
    return array_values(array_filter(
      self::SKILL_FILES,
      fn(string $f) => str_starts_with($f, $prefix),
    ));
  }

  /**
   * Check if installed files are up to date.
   *
   * @param string $moduleRoot
   *   The module root path.
   * @param string $projectRoot
   *   The project root path.
   * @param array<string> $files
   *   Relative file paths to check.
   *
   * @return string
   *   YAML-formatted check result.
   */
  private function checkFiles(
    string $moduleRoot,
    string $projectRoot,
    array $files,
  ): string {
    $statuses = [];
    $allCurrent = TRUE;

    foreach ($files as $relative) {
      $source = $moduleRoot . '/' . $relative;
      $dest = $projectRoot . '/' . $relative;

      if (!file_exists($source)) {
        continue;
      }

      if (!file_exists($dest)) {
        $statuses[$relative] = 'NOT INSTALLED';
        $allCurrent = FALSE;
      }
      elseif (md5_file($source) !== md5_file($dest)) {
        $statuses[$relative] = 'OUTDATED';
        $allCurrent = FALSE;
      }
      else {
        $statuses[$relative] = 'up to date';
      }
    }

    if ($allCurrent) {
      return $this->success(
        'All skill files are up to date.',
        ['files' => $statuses]
      );
    }

    return $this->yaml([
      'success' => FALSE,
      'message' => 'Skill files need updating. Run: drush analyze:setup-ai (vendor/bin/dr analyze:setup-ai on Drupal 12)',
      'files' => $statuses,
    ]);
  }

  /**
   * Install skill files to the project root.
   *
   * @param string $moduleRoot
   *   The module root path.
   * @param string $projectRoot
   *   The project root path.
   * @param array<string> $files
   *   Relative file paths to install.
   *
   * @return string
   *   YAML-formatted install result.
   */
  private function installFiles(
    string $moduleRoot,
    string $projectRoot,
    array $files,
  ): string {
    $results = [];

    foreach ($files as $relative) {
      $source = $moduleRoot . '/' . $relative;
      $dest = $projectRoot . '/' . $relative;

      if (!file_exists($source)) {
        $results[] = sprintf(
          'Source not found: %s',
          $relative,
        );
        continue;
      }

      $destDir = dirname($dest);
      if (!is_dir($destDir)) {
        if (!@mkdir($destDir, 0755, TRUE)) {
          $results[] = sprintf(
            'Error: failed to create directory %s',
            $destDir,
          );
          continue;
        }
      }

      $action = file_exists($dest) ? 'updated' : 'installed';
      if (!@copy($source, $dest)) {
        $results[] = sprintf(
          'Error: failed to copy %s to %s',
          $relative,
          $dest,
        );
        continue;
      }
      $results[] = sprintf(
        '%s %s at %s',
        basename($relative),
        $action,
        $relative,
      );
    }

    return $this->success(
      'AI skill files installed.',
      ['files' => $results]
    );
  }

}
