<?php
namespace verbb\forest\errors;

use Throwable;

/**
 * Every exception Forest throws itself implements this, so one catch covers them all.
 */
interface ForestExceptionInterface extends Throwable
{
}
