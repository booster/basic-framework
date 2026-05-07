<?php

namespace Basic\Http\Response\Type;

enum Type: string
{
    case HTML = 'text/html';
    case JSON = 'application/json';
}
