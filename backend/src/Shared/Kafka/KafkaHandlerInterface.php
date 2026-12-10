<?php

declare(strict_types=1);

namespace App\Shared\Kafka;

use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/**
 * Обработчик событий одного топика. Должен быть идемпотентным: Kafka гарантирует доставку
 * «хотя бы один раз», поэтому то же сообщение может прийти повторно.
 */
#[AutoconfigureTag('app.kafka_handler')]
interface KafkaHandlerInterface
{
    public static function topic(): string;

    public function handle(EventEnvelope $event): void;
}
