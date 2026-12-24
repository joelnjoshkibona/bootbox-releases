<?php

namespace App\Platform\Support\DocumentLines;

use App\Platform\Support\ApplicationException;

/** the totals the user saw differ from the server's; BaseService answers 409 with the server's totals. */
class LineTotalsChangedException extends ApplicationException {}
