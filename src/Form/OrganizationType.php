<?php

namespace App\Form;

use App\Entity\User;
use App\Entity\Organization;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\HiddenType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\FileType;
use Symfony\Component\Validator\Constraints as Assert;

class OrganizationType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', null, [
                'label' => 'Nom de l\'organisation'
            ])
            // ->add('created_at', null, [
            //     'widget' => 'single_text',
            // ])
            // ->add('is_active')
            ->add('description', null, [
                'label' => 'Présentation rapide'
            ])
            // ->add('users', EntityType::class, [
            //     'class' => User::class,
            //     'choice_label' => 'id',
            //     'multiple' => true,
            // ])
            ->add('picture', FileType::class, [
                'label' => 'Logo de l\'organisation',
                'required' => false,
                'mapped' => false,
                'constraints' => [
                    new Assert\File(
                        mimeTypes: ['image/jpeg', 'image/png', 'image/avif'],
                        mimeTypesMessage: 'Format non autorisé.',
                    )
                ],
                'attr' => [
                    'accept' => '.jpg, .png, .avif',
                ]
            ])

            // Fiche d'identité : tout est facultatif. Les champs peuvent être
            // pré-remplis par la recherche SIREN/SIRET, et restent modifiables.
            // Leurs règles de validation sont sur l'entité Organization.
            ->add('siren', TextType::class, [
                'label' => 'SIREN',
                'required' => false,
                'attr' => ['inputmode' => 'numeric', 'autocomplete' => 'off'],
            ])
            ->add('siret', TextType::class, [
                'label' => 'SIRET',
                'required' => false,
                'help' => 'Laissez vide si l\'adresse est celle du siège social.',
                'attr' => ['inputmode' => 'numeric', 'autocomplete' => 'off'],
            ])
            ->add('rna', TextType::class, [
                'label' => 'Numéro RNA',
                'required' => false,
                'help' => 'Répertoire national des associations, par exemple W751234567.',
                'attr' => ['autocomplete' => 'off'],
            ])
            ->add('acronym', TextType::class, [
                'label' => 'Sigle',
                'required' => false,
            ])
            ->add('address', TextType::class, [
                'label' => 'Adresse',
                'required' => false,
                'attr' => ['autocomplete' => 'address-line1'],
            ])
            ->add('addressComplement', TextType::class, [
                'label' => 'Complément d\'adresse',
                'required' => false,
                'help' => 'Bâtiment, boîte postale, lieu-dit…',
                'attr' => ['autocomplete' => 'address-line2'],
            ])
            ->add('postalCode', TextType::class, [
                'label' => 'Code postal',
                'required' => false,
                'attr' => ['autocomplete' => 'postal-code'],
            ])
            ->add('city', TextType::class, [
                'label' => 'Ville',
                'required' => false,
                'attr' => ['autocomplete' => 'address-level2'],
            ])
            // Pas de saisie : seule la recherche la renseigne. Contrôlée tout de
            // même, car un champ caché reste modifiable depuis le navigateur.
            ->add('legalCategoryCode', HiddenType::class, [
                'required' => false,
                'constraints' => [
                    new Assert\Regex(pattern: '/^\d{4}$/', message: 'La catégorie juridique n\'est pas valide.'),
                ],
            ])
        ;

        // Nettoyage de la saisie AVANT la validation : les contraintes de
        // l'entité attendent des numéros sans espaces ni points.
        foreach (['siren', 'siret'] as $field) {
            $builder->get($field)->addModelTransformer(new CallbackTransformer(
                static fn (?string $value): ?string => $value,
                static fn (?string $value): ?string => self::withoutSeparators($value),
            ));
        }

        $builder->get('rna')->addModelTransformer(new CallbackTransformer(
            static fn (?string $value): ?string => $value,
            static function (?string $value): ?string {
                $value = self::withoutSeparators($value);

                return null === $value ? null : mb_strtoupper($value);
            },
        ));
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Organization::class,
        ]);
    }

    /**
     * « 552 032 534 », « 552.032.534 » → « 552032534 ». Ne retire que les
     * séparateurs (espaces, y compris insécables, points, tirets) : une
     * lettre reste, pour que la validation la signale au lieu de l'effacer
     * en silence. Vide → null.
     */
    private static function withoutSeparators(?string $value): ?string
    {
        if (null === $value) {
            return null;
        }

        $value = preg_replace('/[\s.\-\x{00A0}\x{202F}]+/u', '', $value) ?? $value;

        return '' === $value ? null : $value;
    }
}
