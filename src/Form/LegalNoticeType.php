<?php

namespace App\Form;

use App\Entity\LegalNotice;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/** Les mentions légales, en Markdown. Vider le champ retire la page. */
class LegalNoticeType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('content', TextareaType::class, [
            'label' => 'Texte des mentions légales',
            'required' => false,
            'empty_data' => '',
            'attr' => ['rows' => 24, 'class' => 'font-monospace small'],
            'help' => 'En Markdown : ## pour un titre, **gras**, - pour une liste, [texte](https://adresse) pour un lien. Le HTML est affiché tel quel, sans être interprété. Videz le champ pour retirer la page.',
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => LegalNotice::class,
        ]);
    }
}
