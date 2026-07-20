<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

class AiChatSession extends Model
{
    protected $name = 'ai_chat_session';
    protected $autoWriteTimestamp = 'datetime';
    protected $createTime = 'created_time';
    protected $updateTime = 'updated_time';
    protected $deleteTime = 'deleted_time';
}