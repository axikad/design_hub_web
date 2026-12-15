<?php

namespace App\Support;

final class ContactUsSettings
{
    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'pageEnabled' => true,
            'heading' => 'Contact us',
            'description' => 'Need help? Choose the most convenient way to contact our support team.',
            'emailEnabled' => false,
            'email' => '',
            'phoneEnabled' => false,
            'phone' => '',
            'whatsappEnabled' => false,
            'whatsappNumber' => '',
            'addressEnabled' => false,
            'address' => '',
            'businessHours' => '',
            'mapEnabled' => false,
            'mapUrl' => '',
        ];
    }

    /** @param array<string, mixed>|null $settings
     * @return array<string, mixed>
     */
    public static function merge(?array $settings): array
    {
        return array_replace(self::defaults(), $settings ?? []);
    }

    /** @param array<string, mixed>|null $settings
     * @return array<string, mixed>
     */
    public static function api(?array $settings): array
    {
        $settings = self::merge($settings);
        $email = trim((string) $settings['email']);
        $phone = trim((string) $settings['phone']);
        $whatsapp = preg_replace('/\D+/', '', (string) $settings['whatsappNumber']) ?: '';
        $mapUrl = trim((string) $settings['mapUrl']);

        return [
            'enabled' => (bool) $settings['pageEnabled'],
            'heading' => trim((string) $settings['heading']),
            'description' => trim((string) $settings['description']),
            'email' => (bool) $settings['emailEnabled'] && $email !== '' ? [
                'enabled' => true,
                'value' => $email,
                'actionUrl' => 'mailto:'.$email,
            ] : ['enabled' => false, 'value' => null, 'actionUrl' => null],
            'phone' => (bool) $settings['phoneEnabled'] && $phone !== '' ? [
                'enabled' => true,
                'value' => $phone,
                'actionUrl' => 'tel:'.preg_replace('/[^0-9+]/', '', $phone),
            ] : ['enabled' => false, 'value' => null, 'actionUrl' => null],
            'whatsapp' => (bool) $settings['whatsappEnabled'] && $whatsapp !== '' ? [
                'enabled' => true,
                'value' => $whatsapp,
                'actionUrl' => 'https://wa.me/'.$whatsapp,
            ] : ['enabled' => false, 'value' => null, 'actionUrl' => null],
            'address' => (bool) $settings['addressEnabled'] && filled($settings['address']) ? [
                'enabled' => true,
                'value' => trim((string) $settings['address']),
            ] : ['enabled' => false, 'value' => null],
            'businessHours' => trim((string) $settings['businessHours']) ?: null,
            'map' => (bool) $settings['mapEnabled'] && $mapUrl !== '' ? [
                'enabled' => true,
                'actionUrl' => $mapUrl,
            ] : ['enabled' => false, 'actionUrl' => null],
        ];
    }
}
