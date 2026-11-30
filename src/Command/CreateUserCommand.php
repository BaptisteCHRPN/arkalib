<?php

namespace App\Command;

use App\Service\AccountCreator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'app:create-user',
    description: 'Crée un utilisateur : email, mot de passe, compte vérifié (true/false) et rôle.',
)]
class CreateUserCommand extends Command
{
    private const ALLOWED_ROLES = ['ROLE_USER', 'ROLE_ADMIN', 'ROLE_SUPER_ADMIN'];

    public function __construct(
        private readonly AccountCreator $accountCreator,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::REQUIRED, 'Adresse email')
            ->addArgument('password', InputArgument::REQUIRED, 'Mot de passe en clair')
            ->addArgument('verified', InputArgument::OPTIONAL, 'Compte vérifié : true ou false', 'true')
            ->addArgument('role', InputArgument::OPTIONAL, 'ROLE_USER, ROLE_ADMIN ou ROLE_SUPER_ADMIN', 'ROLE_USER')
            ->addOption('firstname', null, InputOption::VALUE_REQUIRED, 'Prénom (sans lui, il sera demandé à la première connexion)')
            ->setHelp(<<<'HELP'
                Exemples :

                  <info>php bin/console app:create-user admin@arkalib.fr Motdepasse123 true ROLE_ADMIN --firstname=Marie</info>
                  <info>php bin/console app:create-user membre@arkalib.fr Motdepasse123</info>
                HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $email = $input->getArgument('email');
        $password = $input->getArgument('password');

        // Accepte true/false, 1/0, yes/no... et renvoie null si la valeur est incomprise.
        $verified = filter_var($input->getArgument('verified'), FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);

        // "admin" et "role_admin" sont acceptés au même titre que "ROLE_ADMIN".
        $role = strtoupper($input->getArgument('role'));
        if (!str_starts_with($role, 'ROLE_')) {
            $role = 'ROLE_' . $role;
        }

        if (null === $verified) {
            $io->error(sprintf(
                'Le 3e argument doit valoir true ou false, "%s" reçu.',
                $input->getArgument('verified')
            ));

            return Command::INVALID;
        }

        if (!in_array($role, self::ALLOWED_ROLES, true)) {
            $io->error(sprintf(
                'Rôle inconnu "%s". Rôles autorisés : %s.',
                $role,
                implode(', ', self::ALLOWED_ROLES)
            ));

            return Command::INVALID;
        }

        try {
            $this->accountCreator->create($email, $password, $input->getOption('firstname'), $verified, [$role]);
        } catch (\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());

            return Command::INVALID;
        } catch (\DomainException $exception) {
            $io->error($exception->getMessage());

            return Command::FAILURE;
        }

        $io->success(sprintf(
            'Utilisateur %s créé (rôle : %s, vérifié : %s).',
            $email,
            $role,
            $verified ? 'oui' : 'non'
        ));

        return Command::SUCCESS;
    }
}
