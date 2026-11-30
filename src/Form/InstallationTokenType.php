<?php

namespace App\Form;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * Premier écran de l'assistant : le jeton donné par `arkalib:install`.
 * Sa justesse est vérifiée par le contrôleur (InstallationToken).
 */
class InstallationTokenType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('token', TextType::class, [
            'label' => 'Jeton d\'installation',
            'help' => 'Il s\'affiche quand vous lancez la commande sur le serveur.',
            'constraints' => [new NotBlank(message: 'Saisissez le jeton.')],
            'attr' => ['autocomplete' => 'off', 'spellcheck' => 'false', 'autofocus' => true],
        ]);
    }
}
