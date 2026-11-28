<?php

namespace App\Form;

use App\Entity\User;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\IsTrue;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\RepeatedType;

class RegistrationFormType extends AbstractType
{
    public function __construct(
        #[Autowire(param: 'public_showcase_enabled')] private bool $showcaseEnabled,
    ) {}

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            // Verrouillée sur l'adresse de l'invitation : un champ désactivé
            // ignore ce qui est envoyé et garde la valeur posée par le contrôleur.
            ->add('email', null, [
                'label' => false,
                'disabled' => $options['email_locked'],
                'attr' => [
                    'placeholder' => "Email"
                ]
            ])
        ;

        // Les CGU n'existent qu'avec la vitrine (PUBLIC_SHOWCASE_ENABLED) : sans
        // elle, la case à cocher renverrait vers une page introuvable.
        if ($this->showcaseEnabled) {
            $builder->add('agreeTerms', CheckboxType::class, [
                'label' => 'J\'accepte les conditions d\'utilisation',
                'mapped' => false,
                'constraints' => [
                    new IsTrue(
                        message: 'Vous devez accepter nos conditions d\'utilisation.',
                    ),
                ],
            ]);
        }

        $builder
            ->add('plainPassword', RepeatedType::class, [
                'type' => PasswordType::class,
                'invalid_message' => 'Les mots de passes ne correspondent pas.',
                'options' => ['attr' => ['class' => 'password-field']],
                'required' => true,
                'first_options'  => ['label' => false,
                                     'attr' => [
                                        'placeholder' => "Mot de passe"
                                     ]
                                    ],
                'second_options' => ['label' => false,
                                      'attr' => [
                                        'placeholder' => 'Comfirmez le mot de passe'
                                      ]
                                    ],
                // instead of being set onto the object directly,
                // this is read and encoded in the controller
                'mapped' => false,
                'attr' => ['autocomplete' => 'new-password'],
                'constraints' => [
                    new NotBlank(
                        message: 'Veuillez renseigner un mot de passe.',
                    ),
                    new Length(
                        min: 6,
                        // max length allowed by Symfony for security reasons
                        max: 4096,
                        minMessage: 'Votre mot de passe doit contenir au moins {{ limit }} caractères.',
                    ),
                ],
            ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => User::class,
            'email_locked' => false,
        ]);
        $resolver->setAllowedTypes('email_locked', 'bool');
    }
}
