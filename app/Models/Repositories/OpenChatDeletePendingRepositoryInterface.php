<?php

declare(strict_types=1);

namespace App\Models\Repositories;

interface OpenChatDeletePendingRepositoryInterface
{
    /** 削除候補に追加（既に積まれていれば何もしない） */
    public function add(int $open_chat_id): void;

    public function remove(int $open_chat_id): void;

    /**
     * @return int[] 検出が古い順
     */
    public function getAll(): array;

    public function count(): int;
}
