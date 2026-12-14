<?php

namespace App\Form;

use App\Entity\Budget;
use App\Entity\Organization;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\DateType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

class BudgetType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('name', null, [
                'label' => 'Nom',
            ])
            ->add('start_date', DateType::class, [
                'widget' => 'single_text',
                'html5' => false,
                'format' => 'dd/MM/yyyy',
                'label' => 'Date de début',
                'attr' => [
                    'data-controller' => 'date-paste',
                    'autocomplete' => 'off',
                ],
            ])
            ->add('end_date', DateType::class, [
                'widget' => 'single_text',
                'html5' => false,
                'format' => 'dd/MM/yyyy',
                'label' => 'Date de fin',
                'attr' => [
                    'data-controller' => 'date-paste',
                    'autocomplete' => 'off',
                ],
            ])
            ->add('opening_balance', MoneyType::class, [
                'label' => 'Solde du compte au début du budget',
                'currency' => 'EUR',
                // Chaîne et non float : la colonne est un decimal exact.
                'input' => 'string',
                // Facultatif : sans lui, la trésorerie théorique ne s'affiche pas.
                'required' => false,
                'help' => 'Le montant inscrit sur votre relevé bancaire à la date de début. Facultatif, modifiable plus tard.',
                'attr' => [
                    'data-controller' => 'money-input',
                    'inputmode' => 'decimal',
                ],
            ])

            // ->add('organization', EntityType::class, [
            //     'class' => Organization::class,
            //     'choice_label' => 'id',
            // ])
        ;
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Budget::class,
        ]);
    }
}
