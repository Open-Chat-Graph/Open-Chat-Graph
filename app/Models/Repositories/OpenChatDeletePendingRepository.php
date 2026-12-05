<?php

declare(strict_types=1);

namespace App\Models\Repositories;

class OpenChatDeletePendingRepository implements OpenChatDeletePendingRepositoryInterface
{
    public function add(int $open_chat_id): void
    {
        DB::execute(
            "INSERT IGNORE INTO open_chat_delete_pending (open_chat_id) VALUES (:open_chat_id)",
            ['open_chat_id' => $open_chat_id]
        );
    }

    public function remove(int $open_chat_id): void
    {
        DB::execute(
            "DELETE FROM open_chat_delete_pending WHERE open_chat_id = :open_chat_id",
            ['open_chat_id' => $open_chat_id]
        );
    }

    public function getAll(): array
    {
        return array_map(
            'intval',
            DB::execute("SELECT open_chat_id FROM open_chat_delete_pending ORDER BY detected_at ASC, open_chat_id ASC")
                ->fetchAll(\PDO::FETCH_COLUMN)
        );
    }

    public function count(): int
    {
        return (int)DB::fetchColumn("SELECT COUNT(*) FROM open_chat_delete_pending");
    }
}
