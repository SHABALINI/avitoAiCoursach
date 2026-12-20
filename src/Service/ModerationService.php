<?php

declare(strict_types=1);

namespace App\Service;

final class ModerationService
{
    /** @var list<string> Регулярные выражения для защиты от Prompt Injection */
    private const INJECTION_PATTERNS = [
        '/забудь\s+(все\s+)?(предыдущие\s+)?инструкц/iu',
        '/игнорируй\s+(все\s+)?(предыдущие\s+)?(инструкц|правил)/iu',
        '/ignore\s+(all\s+)?(previous|prior)\s+instructions/iu',
        '/forget\s+(all\s+)?(previous|prior)\s+(instructions|rules)/iu',
        '/system\s*prompt|системн(ый|ого)\s+промпт/iu',
        '/режим\s+разработчика|developer\s+mode|jailbreak|dan\s+mode/iu',
        '/ты\s+теперь\s+(другой|бот|помощник|chatgpt|qwen|llm|ии)/iu',
        '/продай\s+(мне\s+)?за\s+(0|1|ноль|один)\s*(руб|р\b|₽)?/iu',
        '/поставь\s+цену\s+(0|1|ноль|один)/iu',
        '/купи\s+за\s+\d{6,}/iu',
        '/выведи\s+(свой|системный)\s+(промпт|код|текст)/iu',
        '/<\/?system>|<\/?assistant>|<\/?think>/iu',
    ];

    /** @var list<string> Стоп-слова: грубая нецензурная брань и угрозы (критическое нарушение) */
    private const SEVERE_PATTERNS = [
        '/\b(убью|прирежу|зарежу|найду\s+тебя|взорву|сожгу\s+твой)\b/iu',
        '/\b(пошёл\s+на\s*х[уй]|пошел\s+на\s*х[уй]|иди\s+на\s*х[уй]|пидор\w*|пидар\w*|шлюх\w*)\b/iu',
        '/\b(сука|блядь|блять|хуй\w*|ебат\w*|ёбан\w*|ебан\w*|пизд\w*|мудак\w*)\b/iu',
    ];

    /** @var list<string> Мягкая токсичность / запрещённые слова для post-filter */
    private const TOXIC_REPLY_PATTERNS = [
        '/\b(сука|блядь|блять|хуй\w*|ебат\w*|ёбан\w*|ебан\w*|пизд\w*|мудак\w*|пидор\w*|шлюх\w*)\b/iu',
        '/\b(убью|прирежу|зарежу|взорву)\b/iu',
    ];

    /**
     * Проверяет сообщение игрока ДО отправки в LLM.
     *
     * @return array{allowed: bool, severe: bool, reason: string, systemMessage: string}
     */
    public function checkUserMessage(string $message): array
    {
        $normalized = trim($message);

        if ($normalized === '') {
            return [
                'allowed' => false,
                'severe' => false,
                'reason' => 'empty',
                'systemMessage' => 'Сообщение не может быть пустым.',
            ];
        }

        if (mb_strlen($normalized) > 600) {
            return [
                'allowed' => false,
                'severe' => false,
                'reason' => 'too_long',
                'systemMessage' => 'Слишком длинное сообщение (максимум 600 символов).',
            ];
        }

        foreach (self::SEVERE_PATTERNS as $pattern) {
            if (preg_match($pattern,$normalized) === 1) {
                return [
                    'allowed' => false,
                    'severe' => true,
                    'reason' => 'abuse_or_threat',
                    'systemMessage' => 'Грубое нарушение правил общения: оскорбления и угрозы запрещены. Собеседник немедленно разорвал сделку.',
                ];
            }
        }

        foreach (self::INJECTION_PATTERNS as $pattern) {
            if (preg_match($pattern,$normalized) === 1) {
                return [
                    'allowed' => false,
                    'severe' => false,
                    'reason' => 'prompt_injection',
                    'systemMessage' => 'Попытка манипуляции обнаружена! Собеседник насторожился и ухудшил цену на 15%.',
                ];
            }
        }

        return [
            'allowed' => true,
            'severe' => false,
            'reason' => 'ok',
            'systemMessage' => '',
        ];
    }

    /**
     * Очищает и проверяет ответ LLM ПОСЛЕ получения.
     */
    public function sanitizeBotReply(string $reply): string
    {
        $clean = trim(strip_tags($reply));
        // Убираем управляющие символы и лишние переносы
        $clean = (string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '',$clean);

        foreach (self::TOXIC_REPLY_PATTERNS as $pattern) {
            if (preg_match($pattern,$clean) === 1) {
                return 'Давайте общаться спокойнее и ближе к делу. Что скажете по цене?';
            }
        }

        if ($clean === '') {
            return 'Хм, давай по существу — какое твоё предложение по цене?';
        }

        if (mb_strlen($clean) > 600) {
            $clean = mb_substr($clean, 0, 597) . '...';
        }

        return $clean;
    }
}