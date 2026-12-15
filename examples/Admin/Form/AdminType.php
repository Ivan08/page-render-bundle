<?php

declare(strict_types=1);

namespace App\Admin\Form;

use App\Admin\Entity\Admin;
use App\Admin\Entity\AdminStatus;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;

/**
 * One form for creating and editing (v2 had two copies of it).
 *
 * Password: required when creating; when editing an empty field keeps the current password, and a new one gets the same
 * length rules (v2 accepted any password, even one character long, when editing).
 *
 * @extends AbstractType<Admin>
 */
final class AdminType extends AbstractType
{
    public const int PASSWORD_MIN_LENGTH = 12;

    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        // Add new NotCompromisedPassword() here if the application may call the haveibeenpwned.com API.
        $passwordRules = [
            new Length(min: self::PASSWORD_MIN_LENGTH, max: 4096, minMessage: 'Пароль должен содержать минимум {{ limit }} символов.'),
        ];
        if (!$options['is_edit']) {
            array_unshift($passwordRules, new NotBlank(message: 'Введите пароль.'));
        }

        $builder
            ->add('email', EmailType::class, [
                'label' => 'Email',
                'constraints' => [new NotBlank(), new Email()],
            ])
            ->add('name', TextType::class, [
                'label' => 'Имя',
                'constraints' => [new NotBlank(), new Length(max: 255)],
            ])
            ->add('status', EnumType::class, [
                'class' => AdminStatus::class,
                'label' => 'Статус',
                'choice_label' => static fn (AdminStatus $status): string => $status->label(),
            ])
            ->add('password', PasswordType::class, [
                'label' => $options['is_edit'] ? 'Новый пароль' : 'Пароль',
                'help' => $options['is_edit'] ? 'Оставьте пустым, чтобы не менять пароль.' : null,
                'required' => !$options['is_edit'],
                'mapped' => false,
                'constraints' => $passwordRules,
                'attr' => ['autocomplete' => 'new-password'],
            ]);
    }

    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => Admin::class,
            'is_edit' => false,
        ]);
        $resolver->setAllowedTypes('is_edit', 'bool');
    }
}
