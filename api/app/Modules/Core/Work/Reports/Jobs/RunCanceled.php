<?php

namespace App\Modules\Core\Work\Reports\Jobs;

/** Thrown inside a running export when its user canceled it: the job stops, keeps no file and marks nothing failed. */
final class RunCanceled extends \RuntimeException {}
