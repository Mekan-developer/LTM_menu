<?php

namespace App\Enums;

enum WaiterCallType: string
{
    case Bill = 'bill';     // гость просит счёт
    case Other = 'other';   // всё остальное — что нужно, гость пишет в комментарии
}
