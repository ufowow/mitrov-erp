<?php

namespace App\Services\Telegram;

/**
 * The way a message reaches Telegram (spec §15.7). The only implementation
 * is the Bot API HTTP call; the tests replace the binding with a fake
 * (the same pattern as CostingStrategy).
 */
interface TelegramTransport
{
    /**
     * Sends the HTML message to the chat. Throws when Telegram does not
     * accept it — the worker handles the retry.
     *
     * @throws TelegramTransportException
     */
    public function send(string $chatId, string $html): void;

    /**
     * Sends a file (the purchase request PDF, stage 16) with a caption.
     *
     * @throws TelegramTransportException
     */
    public function sendDocument(string $chatId, string $filename, string $content, string $caption): void;
}
