<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

class AiChatMessage extends Model
{
    protected $name = 'ai_chat_message';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = false;
}