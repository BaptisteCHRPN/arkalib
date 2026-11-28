<?php

namespace App\Form;

use App\Entity\InstanceSettings;
use App\Enum\OrganizationCreationPolicy;
use App\Enum\RegistrationPolicy;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\Extension\Core\Type\TimezoneType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * Les paramètres de l'instance, réglés par un administrateur global.
 *
 * Les contraintes de validation sont portées par l'entité : l'assistant
 * d'installation réutilisera les mêmes champs, écran par écran.
 */
class InstanceSettingsType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            // ─── Identité ───
            // `empty_data` : un champ vidé arrive en null, que les setters
            // typés `string` refuseraient avant que NotBlank ait pu le dire.
            ->add('name', TextType::class, [
                'label' => 'Nom de l\'instance',
                'empty_data' => '',
                'help' => 'Affiché dans les titres des pages et dans les e-mails.',
            ])
            ->add('tagline', TextType::class, [
                'label' => 'Slogan',
                'empty_data' => '',
                'help' => 'Affiché sur les pages de connexion et d\'inscription.',
            ])
            ->add('contactEmail', EmailType::class, [
                'label' => 'E-mail de contact',
                'required' => false,
                'help' => 'L\'adresse à laquelle les utilisateurs peuvent joindre l\'exploitant de l\'instance.',
            ])
            ->add('timezone', TimezoneType::class, [
                'label' => 'Fuseau horaire',
                'preferred_choices' => ['Europe/Paris'],
            ])

            // ─── Politique d'accès ───
            ->add('registrationPolicy', EnumType::class, [
                'class' => RegistrationPolicy::class,
                'label' => 'Inscriptions',
                'expanded' => true,
                'choice_label' => static fn (RegistrationPolicy $policy): string => $policy->label(),
            ])
            ->add('emailVerificationRequired', CheckboxType::class, [
                'label' => 'Exiger la vérification de l\'adresse e-mail avant la première connexion',
                'required' => false,
            ])
            ->add('organizationCreationPolicy', EnumType::class, [
                'class' => OrganizationCreationPolicy::class,
                'label' => 'Création d\'organisations',
                'help' => 'Administrateurs de l\'instance : les comptes ayant accès au back-office, pas les administrateurs d\'une association.',
                'expanded' => true,
                'choice_label' => static fn (OrganizationCreationPolicy $policy): string => $policy->label(),
            ])

            // ─── E-mails ───
            ->add('senderName', TextType::class, [
                'label' => 'Nom de l\'expéditeur',
                'required' => false,
                'help' => 'Laissé vide, la valeur technique de l\'instance (MAILER_FROM_NAME) s\'applique.',
            ])
            ->add('senderEmail', EmailType::class, [
                'label' => 'Adresse de l\'expéditeur',
                'required' => false,
                'help' => 'Laissée vide, la valeur technique de l\'instance (MAILER_FROM_ADDRESS) s\'applique.',
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => InstanceSettings::class,
        ]);
    }
}
