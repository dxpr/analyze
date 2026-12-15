<?php

declare(strict_types=1);

namespace Drupal\analyze\Command;

use Drupal\analyze\Service\AnalyzeBatchService;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Runs batch analysis across content.
 */
#[AsCommand(
  name: 'analyze:batch',
  description: 'Run batch analysis across content.',
  aliases: ['ab'],
)]
class AnalyzeBatchCommand extends AnalyzeCommandBase {

  /**
   * Constructs an AnalyzeBatchCommand object.
   *
   * @param \Drupal\analyze\Service\AnalyzeBatchService $batchService
   *   The batch service.
   */
  public function __construct(
    #[Autowire(service: 'analyze.batch_service')]
    protected AnalyzeBatchService $batchService,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function configure(): void {
    $this
      ->addOption('analyzers', NULL, InputOption::VALUE_REQUIRED, 'Comma-separated analyzer plugin IDs (default: all batch-capable)', '')
      ->addOption('types', NULL, InputOption::VALUE_REQUIRED, 'Comma-separated entity type:bundle pairs (e.g., node:article,node:page)', '')
      ->addOption('limit', NULL, InputOption::VALUE_REQUIRED, 'Maximum entities to process (0 for no limit)', 0)
      ->addOption('force', NULL, InputOption::VALUE_NONE, 'Force re-analysis even if results exist')
      ->addOption('list', NULL, InputOption::VALUE_NONE, 'List available batch-capable analyzers and exit')
      ->addOption('status', NULL, InputOption::VALUE_NONE, 'Show analysis coverage status and exit')
      ->addUsage('')
      ->addUsage('--analyzers=sentiments,brand_voice')
      ->addUsage('--types=node:article --limit=50 --force')
      ->addUsage('--list')
      ->addUsage('--status');
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(InputInterface $input, OutputInterface $output): int {
    $io = new SymfonyStyle($input, $output);

    $this->switchToAdmin();
    try {
      $this->runBatch($input, $output, $io);
    }
    finally {
      $this->switchBack();
    }

    return Command::SUCCESS;
  }

  /**
   * Runs the batch analysis, or lists or reports on it.
   *
   * @param \Symfony\Component\Console\Input\InputInterface $input
   *   The command input.
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The command output.
   * @param \Symfony\Component\Console\Style\SymfonyStyle $io
   *   The styled input and output.
   */
  private function runBatch(InputInterface $input, OutputInterface $output, SymfonyStyle $io): void {
    $available = $this->batchService->getBatchableAnalyzers();

    if (empty($available)) {
      $this->log($output, 'warning', 'No analyzers support batch processing. Install modules that implement BatchableAnalyzerInterface.');
      return;
    }

    if ($input->getOption('list')) {
      $this->log($output, 'notice', 'Available batch-capable analyzers:');
      foreach ($available as $id => $label) {
        $this->log($output, 'notice', '  @id: @label', [
          '@id' => $id,
          '@label' => $label,
        ]);
      }
      return;
    }

    $analyzer_ids = !empty($input->getOption('analyzers'))
      ? explode(',', (string) $input->getOption('analyzers'))
      : array_keys($available);

    // Validate analyzer IDs.
    foreach ($analyzer_ids as $id) {
      if (!isset($available[$id])) {
        $this->log($output, 'error', 'Unknown analyzer "@id". Use --list to see available analyzers.', [
          '@id' => $id,
        ]);
        return;
      }
    }

    $types = !empty($input->getOption('types'))
      ? explode(',', (string) $input->getOption('types'))
      : array_keys($this->batchService->getAvailableEntityBundles($analyzer_ids));

    if (empty($types)) {
      $this->log($output, 'warning', 'No content types have the selected analyzers enabled. Enable analyzers at /admin/config/content/analyze-settings first.');
      return;
    }

    // --status: show coverage and exit.
    if ($input->getOption('status')) {
      $this->showStatus($output, $io, $analyzer_ids, $types, $available);
      return;
    }

    $force = (bool) $input->getOption('force');
    $limit = (int) $input->getOption('limit');

    $entities = $this->batchService->getEntitiesForAnalysis(
      $analyzer_ids,
      $types,
      $force,
      $limit
    );

    if (empty($entities)) {
      $this->log($output, 'success', 'All entities are up to date. Nothing to process.');
      return;
    }

    $total = count($entities);
    $analyzer_names = implode(', ', array_intersect_key($available, array_flip($analyzer_ids)));

    // Confirmation prompt: tell the user what's about to happen.
    $this->log($output, 'notice', 'Will process @count entities with @analyzers.', [
      '@count' => $total,
      '@analyzers' => $analyzer_names,
    ]);
    $this->log($output, 'notice', 'Some analyzers use external API requests that may incur costs.');

    if (!$io->confirm('Continue?', TRUE)) {
      $this->log($output, 'notice', 'Cancelled.');
      return;
    }

    $processed = 0;
    $failed = 0;
    $rate_limited = 0;
    $errors = [];
    $entity_num = 0;

    foreach ($entities as $entity_data) {
      $entity_num++;
      $io->write($this->format('  [@num/@total] @type @id ... ', [
        '@num' => $entity_num,
        '@total' => $total,
        '@type' => $entity_data['entity_type'],
        '@id' => $entity_data['entity_id'],
      ]));

      $context = [
        'sandbox' => ['total_entities' => 1],
        'results' => [
          'processed' => 0,
          'failed' => 0,
          'rate_limited' => 0,
          'errors' => [],
        ],
      ];

      $this->batchService->processBatch(
        [$entity_data],
        $analyzer_ids,
        $force,
        1,
        $context
      );

      if ($context['results']['failed'] > 0) {
        $failed++;
        $io->writeln('<fg=red>FAILED</>');
      }
      else {
        $processed++;
        $io->writeln('<fg=green>OK</>');
      }

      $rate_limited += $context['results']['rate_limited'];
      $errors = array_merge($errors, $context['results']['errors']);
    }

    // Final summary.
    if (!empty($errors)) {
      $io->writeln('');
      foreach ($errors as $error) {
        $this->log($output, 'error', (string) $error);
      }
    }

    $summary = $this->format('Batch complete: @ok succeeded, @fail failed out of @total with @analyzers.', [
      '@ok' => $processed,
      '@fail' => $failed,
      '@total' => $total,
      '@analyzers' => $analyzer_names,
    ]);

    if ($rate_limited > 0) {
      $summary .= ' ' . $this->format('(@rl rate-limited after retries)', ['@rl' => $rate_limited]);
    }

    $this->log($output, $failed > 0 ? 'warning' : 'success', '@summary', ['@summary' => $summary]);
  }

  /**
   * Show analysis coverage status.
   *
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The command output.
   * @param \Symfony\Component\Console\Style\SymfonyStyle $io
   *   The styled input and output.
   * @param array<string> $analyzer_ids
   *   Analyzer plugin IDs.
   * @param array<string> $types
   *   Entity type:bundle pairs.
   * @param array<string, string> $available
   *   Available analyzers keyed by ID => label.
   */
  private function showStatus(OutputInterface $output, SymfonyStyle $io, array $analyzer_ids, array $types, array $available): void {
    $status = $this->batchService->getAnalysisStatus($analyzer_ids, $types);

    if (empty($status)) {
      $this->log($output, 'notice', 'No content found for the selected analyzers and types.');
      return;
    }

    $rows = [];
    $total_pending = 0;
    foreach ($status as $info) {
      $pending_str = (string) $info['pending'];
      if ($info['pending_approximate']) {
        $pending_str = '>' . $pending_str;
      }
      $analyzed = $info['total'] - $info['pending'];
      if ($info['pending_approximate']) {
        $coverage = '<' . round(($analyzed / $info['total']) * 100) . '%';
      }
      else {
        $coverage = $info['total'] > 0
          ? round(($analyzed / $info['total']) * 100) . '%'
          : '–';
      }
      $rows[] = [
        $info['label'],
        $info['total'],
        $pending_str,
        $coverage,
      ];
      $total_pending += $info['pending'];
    }

    $io->table(
      ['Bundle', 'Total', 'Pending', 'Coverage'],
      $rows,
    );

    $analyzer_names = implode(', ', array_intersect_key($available, array_flip($analyzer_ids)));
    $this->log($output, 'notice', 'Analyzers: @names', ['@names' => $analyzer_names]);

    if ($total_pending > 0) {
      $this->log($output, 'notice', 'Run "analyze:batch" to process pending entities.');
    }
    else {
      $this->log($output, 'success', 'All entities are up to date.');
    }
  }

}
