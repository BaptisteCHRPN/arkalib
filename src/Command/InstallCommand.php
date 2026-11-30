<?php

namespace App\Command;

use App\Service\InstallationToken;
use App\Service\InstanceSettingsProvider;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Premier pas d'une installation : donne le jeton que l'assistant web exige.
 *
 * Seul quelqu'un qui a la main sur le serveur peut lancer cette commande :
 * c'est ce qui empêche un inconnu de terminer l'installation à sa place,
 * entre la mise en ligne et la venue de l'exploitant.
 */
#[AsCommand(
    name: 'arkalib:install',
    description: 'Donne le jeton à saisir dans l\'assistant d\'installation (/installation).',
)]
final class InstallCommand extends Command
{
    public function __construct(
        private InstanceSettingsProvider $instance,
        private InstallationToken $token,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ($this->instance->settings()->isInstalled()) {
            $io->error('Arkalib est déjà installé : l\'assistant n\'est plus disponible. Les réglages se modifient dans le back-office, page « Paramètres de l\'instance ».');

            return Command::FAILURE;
        }

        $token = $this->token->generate();

        $io->title('Installation d\'Arkalib');
        $io->text([
            'Ouvrez l\'adresse de votre instance suivie de /installation dans un navigateur,',
            'puis saisissez ce jeton :',
        ]);
        $io->newLine();
        $io->writeln('    <info>' . $token . '</info>');
        $io->newLine();
        $io->note('Relancer cette commande remplace le jeton. Il est détruit à la fin de l\'installation.');

        return Command::SUCCESS;
    }
}
