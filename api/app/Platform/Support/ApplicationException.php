<?php

namespace App\Platform\Support;

class ApplicationException extends \Exception
{
    protected $data;

    protected $message;

    /**
     * @param  mixed  $data  Extra payload returned as the response's `data` key
     *                       (see Helpers::error()) -- NOT an HTTP status code.
     *                       The actual HTTP status is fixed at 422 by every
     *                       generated Service's own `catch (ApplicationException $e)`
     *                       branch (`Helpers::error($e->getMessage(), 422, $e->getData())`),
     *                       regardless of what's passed here. `new ApplicationException($msg, 422)`
     *                       silently stores 422 into the data payload, not the
     *                       response status -- a recurring footgun, confirmed
     *                       causing one real incident.
     */
    public function __construct($message, $data = [])
    {
        parent::__construct($message);
        $this->data = $data;
    }

    public function getData()
    {
        return $this->data;
    }
}
