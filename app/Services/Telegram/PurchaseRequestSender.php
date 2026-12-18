<?php

namespace App\Services\Telegram;

use App\Models\Document;
use App\Models\User;
use App\Services\DocumentService;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Отправка файла заявки на закупку в общий чат мастерской (этап 16,
 * discovery §7, ответ №9). Отметка «отправлен» ставится только после
 * успешной отправки; нет чата — ошибка валидации, ничего не меняется.
 */
class PurchaseRequestSender
{
    public function __construct(
        protected TelegramTransport $transport,
        protected DocumentService $documents,
    ) {}

    public function send(Document $document, User $user): Document
    {
        $chatId = (string) ($document->order->tenant->settings['telegram.chat_id'] ?? '');

        if ($chatId === '') {
            throw ValidationException::withMessages([
                'telegram_chat_id' => __('Укажите Chat ID чата закупок в настройках.'),
            ]);
        }

        // PDF удалён с диска (или не сгенерирован) — Telegram получил бы
        // пустой «документ» и ответил невнятным 400. Своё сообщение с
        // реальной причиной уходит в тот же catch контроллера.
        if ($document->file_path === null || ! Storage::disk('local')->exists($document->file_path)) {
            throw new TelegramTransportException(
                __('Файл заявки :number не найден на диске.', ['number' => $document->number]),
                statusCode: 404,
            );
        }

        $content = (string) Storage::disk('local')->get($document->file_path);

        $this->transport->sendDocument(
            $chatId,
            $document->number.'.pdf',
            $content,
            __('Заявка на закупку :number, заказ :order', [
                'number' => $document->number,
                'order' => $document->order->number,
            ]),
        );

        return $this->documents->markSent($document, $user);
    }
}
