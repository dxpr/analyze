<?php

declare(strict_types=1);

namespace Drupal\analyze\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Yaml\Yaml;

/**
 * Shared base class for the Analyze console commands.
 *
 * The commands run in Drupal's own console (vendor/bin/dr, Drupal 11.4+) and,
 * through the thin subclasses in src/Drush/Commands, in Drush 12 and 13.
 */
abstract class AnalyzeCommandBase extends Command {

  /**
   * Writes a log line to the error output, as Drush's logger does.
   *
   * Keeping log lines off standard output leaves YAML output parseable.
   *
   * @param \Symfony\Component\Console\Output\OutputInterface $output
   *   The command output.
   * @param string $level
   *   The level label, such as notice, success, warning or error.
   * @param string $message
   *   The message, with @placeholders.
   * @param array<string, string|int> $args
   *   Placeholder replacements.
   */
  protected function log(OutputInterface $output, string $level, string $message, array $args = []): void {
    $stderr = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
    if ($level === 'error' || !$stderr->isQuiet()) {
      $stderr->writeln(' [' . $level . '] ' . $this->format($message, $args));
    }
  }

  /**
   * Replaces @placeholders in a message, like Drush's dt().
   *
   * @param string $message
   *   The message.
   * @param array<string, string|int> $args
   *   Placeholder replacements.
   *
   * @return string
   *   The message with placeholders replaced.
   */
  protected function format(string $message, array $args = []): string {
    return strtr($message, array_map('strval', $args));
  }

  /**
   * Switch to the admin user for elevated operations.
   */
  protected function switchToAdmin(): void {
    // @phpstan-ignore-next-line
    if (!\Drupal::hasContainer()) {
      return;
    }

    try {
      /** @var \Drupal\Core\Session\AccountSwitcherInterface $switcher */
      // @phpstan-ignore-next-line
      $switcher = \Drupal::service('account_switcher');
      /** @var \Drupal\user\UserStorageInterface $storage */
      // @phpstan-ignore-next-line
      $storage = \Drupal::entityTypeManager()->getStorage('user');
      $admin = $storage->load(1);

      if ($admin) {
        $switcher->switchTo($admin);
      }
    }
    catch (\Exception $e) {
      // Silently fail if services aren't available yet.
    }
  }

  /**
   * Switch back to the original user after elevated operations.
   */
  protected function switchBack(): void {
    // @phpstan-ignore-next-line
    if (!\Drupal::hasContainer()) {
      return;
    }

    try {
      /** @var \Drupal\Core\Session\AccountSwitcherInterface $switcher */
      // @phpstan-ignore-next-line
      $switcher = \Drupal::service('account_switcher');
      $switcher->switchBack();
    }
    catch (\Exception $e) {
      // Silently fail if services aren't available yet.
    }
  }

  /**
   * Format data as YAML string.
   *
   * @param array<string, mixed> $data
   *   The data to format.
   * @param int $inline
   *   The level at which to switch to inline YAML.
   *
   * @return string
   *   YAML-formatted string.
   */
  protected function yaml(array $data, int $inline = 4): string {
    return Yaml::dump($data, $inline, 2);
  }

  /**
   * Return a success response as YAML.
   *
   * @param string $message
   *   The success message.
   * @param array<string, mixed> $data
   *   Additional data to include.
   *
   * @return string
   *   YAML-formatted success response.
   */
  protected function success(
    string $message,
    array $data = [],
  ): string {
    return $this->yaml(array_merge([
      'success' => TRUE,
      'message' => $message,
    ], $data));
  }

  /**
   * Return an error response as YAML.
   *
   * @param string $message
   *   The error message.
   * @param array<string, mixed> $errors
   *   Additional error details.
   *
   * @return string
   *   YAML-formatted error response.
   */
  protected function error(
    string $message,
    array $errors = [],
  ): string {
    return $this->yaml(array_merge([
      'success' => FALSE,
      'message' => $message,
    ], $errors ? ['errors' => $errors] : []));
  }

  /**
   * Get the project root directory.
   *
   * Walks up from DRUPAL_ROOT looking for composer.json.
   *
   * @return string|null
   *   The project root path, or NULL if not found.
   */
  protected function getProjectRoot(): ?string {
    $dir = DRUPAL_ROOT;
    for ($i = 0; $i < 5; $i++) {
      if (file_exists($dir . '/composer.json')) {
        return $dir;
      }
      $dir = dirname($dir);
    }
    return NULL;
  }

}
