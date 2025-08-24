<?php

namespace App\Form;

use App\Entity\Page;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\FormEvent;
use Symfony\Component\Form\FormEvents;

class PageType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('title')
            ->add('content')
            ->add(
                'type',
                ChoiceType::class,
                [
                'choices' => [
                    'Sales Page' => 'sales',
                    'Order Page' => 'order',
                    'Upsell Page' => 'upsell',
                    'Thank You Page' => 'thankyou',
                ],
                ]
            );
        $builder->addEventListener(
            FormEvents::PRE_SET_DATA,
            function (FormEvent $event) {
                $page = $event->getData();
                $form = $event->getForm();
                if ($page && in_array($page->getType(), ['order', 'upsell'])) {
                    $form->add(
                        'product',
                        ProductType::class,
                        [
                        'label' => 'Product Details',
                        'required' => false,
                        ]
                    );
                }
            }
        );
        $builder->addEventListener(
            FormEvents::PRE_SUBMIT,
            function (FormEvent $event) {
                $data = $event->getData();
                $form = $event->getForm();
                if (isset($data['type']) && in_array($data['type'], ['order', 'upsell'])) {
                    if (!$form->has('product')) {
                        $form->add(
                            'product',
                            ProductType::class,
                            [
                            'label' => 'Product Details',
                            'required' => false,
                            ]
                        );
                    }
                } else {
                    if ($form->has('product')) {
                        $form->remove('product');
                    }
                }
            }
        );
    }
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults(
            ['data_class' => Page::class,]
        );
    }
}
