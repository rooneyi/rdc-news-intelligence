<?php

declare(strict_types=1);

namespace App\UserInterface\Command;

use App\Application\Auth\PasswordPolicy;
use App\Application\Auth\SessionStore;
use App\Infrastructure\Persistence\Doctrine\Entity\UserEntity;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;

/**
 * Crée un compte ou change son mot de passe. Le mot de passe est demandé sans écho
 * (jamais en argument, pour qu'il ne reste pas dans l'historique du terminal) ;
 * en automatisation, il peut venir de la variable d'environnement USER_PASSWORD.
 */
#[AsCommand(name: 'app:user:create', description: 'Crée un compte (ou réinitialise son mot de passe avec --reset)')]
final class UserCreateCommand extends Command
{
    public function __construct(
        private readonly EntityManagerInterface $em,
        private readonly UserPasswordHasherInterface $hasher,
        private readonly SessionStore $sessions,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('email', InputArgument::OPTIONAL, 'Adresse e-mail du compte')
            ->addOption('role', null, InputOption::VALUE_REQUIRED, 'admin ou analyst', 'admin')
            ->addOption('reset', null, InputOption::VALUE_NONE, 'Change le mot de passe d’un compte existant et ferme ses sessions');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $email = strtolower(trim((string) ($input->getArgument('email') ?? $io->ask('Adresse e-mail'))));
        if (false === filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $io->error('Adresse e-mail invalide.');

            return Command::INVALID;
        }
        $role = match ((string) $input->getOption('role')) {
            'admin' => ['ROLE_ADMIN'],
            'analyst' => ['ROLE_ANALYST'],
            default => null,
        };
        if (null === $role) {
            $io->error('Rôle inconnu : utilisez admin ou analyst.');

            return Command::INVALID;
        }

        $repo = $this->em->getRepository(UserEntity::class);
        $user = $repo->findOneBy(['email' => $email]);
        $reset = (bool) $input->getOption('reset');
        if (null !== $user && !$reset) {
            $io->error('Ce compte existe déjà. Ajoutez --reset pour changer son mot de passe.');

            return Command::FAILURE;
        }
        if (null === $user && $reset) {
            $io->error('Aucun compte avec cette adresse.');

            return Command::FAILURE;
        }

        $password = getenv('USER_PASSWORD') ?: null;
        if (null === $password) {
            $password = (string) $io->askHidden(sprintf('Mot de passe (%d caractères minimum)', PasswordPolicy::MIN_LENGTH));
            if ($password !== (string) $io->askHidden('Confirmez le mot de passe')) {
                $io->error('Les deux saisies diffèrent.');

                return Command::FAILURE;
            }
        }
        $issues = PasswordPolicy::check($password, $email);
        if ([] !== $issues) {
            $io->error('Mot de passe refusé : '.implode(' ; ', $issues).'.');

            return Command::FAILURE;
        }

        $user ??= new UserEntity();
        $user->setEmail($email);
        if (!$reset) {
            $user->setRoles($role);
        }
        $user->setPassword($this->hasher->hashPassword($user, $password));
        $this->em->persist($user);
        $this->em->flush();

        if ($reset) {
            $closed = $this->sessions->closeAllFor((int) $user->getId());
            $io->success(sprintf('Mot de passe changé pour %s (%d session(s) fermée(s)).', $email, $closed));
        } else {
            $io->success(sprintf('Compte créé : %s (%s).', $email, $input->getOption('role')));
        }

        return Command::SUCCESS;
    }
}
