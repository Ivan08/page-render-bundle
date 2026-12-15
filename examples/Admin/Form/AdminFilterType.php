<?php

declare(strict_types=1);

namespace App\Admin\Form;

use App\Admin\Entity\AdminStatus;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;

/**
 * GET filter of the list: ?filter[status]=active. Named ("filter"), so the bundle's own query parameters
 * (page, sort, direction) never reach the form; a nameless filter form needs 'allow_extra_fields' => true.
 *
 * @extends AbstractType<array{status?: AdminStatus|null}>
 */
final class AdminFilterType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->add('status', EnumType::class, [
            'class' => AdminStatus::class,
            'label' => 'Статус',
            'required' => false,
            'placeholder' => 'Все',
            'choice_label' => static fn (AdminStatus $status): string => $status->label(),
        ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'method' => 'GET',
            'csrf_protection' => false,
        ]);
    }

    public function getBlockPrefix(): string
    {
        return 'filter';
    }
}
