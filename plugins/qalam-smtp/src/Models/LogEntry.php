<?php

namespace QalamSmtp\Models;

use Illuminate\Database\Eloquent\Model;

class LogEntry extends Model
{
    public const SENDING = 'sending';

    public const SENT = 'sent';

    public const FAILED = 'failed';

    protected $table = 'qalam_smtp_log';

    protected $fillable = ['to', 'subject', 'mailer', 'status', 'error'];
}
