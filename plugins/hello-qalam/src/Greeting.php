<?php

namespace HelloQalam;

use Illuminate\Database\Eloquent\Model;

class Greeting extends Model
{
    protected $table = 'hello_qalam_greetings';

    protected $fillable = ['post_id', 'title'];
}
