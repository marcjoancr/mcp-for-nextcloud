<?php
/*
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 Sintax (Jhonatan Jaworski) <contato@sintax.tech>
 * SPDX-FileCopyrightText: 2026 MCP for Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
declare(strict_types=1);

namespace OCA\Mcp\Command;

use OCA\Mcp\Mcp\Tools\Results\ToolFailure;
use OCA\Mcp\Modules\Check\BudgetCheck\Debts\BudgetCheckDebtMigration;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

final class BudgetCheckDebts extends Command {
    public function __construct(private BudgetCheckDebtMigration $migration) {
        parent::__construct('mcp:budgetcheck:migrate-debts');
    }

    protected function configure(): void {
        $this->setDescription('Rehearse or migrate one workspace’s legacy internal debts to BudgetCheck.')
            ->addArgument('workspace', InputArgument::REQUIRED, 'Native workspace ID.')
            ->addArgument('manager', InputArgument::REQUIRED, 'Nextcloud UID of a current workspace manager.')
            ->addOption('apply', null, InputOption::VALUE_NONE, 'Import eligible debts and verify native origin hashes.');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int {
        $workspace = filter_var($input->getArgument('workspace'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($workspace === false) {
            $output->writeln('A positive workspace ID is required.');
            return self::INVALID;
        }
        try {
            $counts = $this->migration->run((int)$workspace, (string)$input->getArgument('manager'), (bool)$input->getOption('apply'));
        } catch (ToolFailure $error) {
            $output->writeln($error->getMessage(), OutputInterface::OUTPUT_RAW);
            return self::FAILURE;
        }
        $output->writeln(json_encode($counts, JSON_THROW_ON_ERROR));
        return $counts['needsReview'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
