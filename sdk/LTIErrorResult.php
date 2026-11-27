<?php
/*
 * Please do NOT edit this class to ensure that the code remains executable.
 */

namespace ITRechtKanzlei\LegalText\Sdk;

use SimpleXMLElement;

class LTIErrorResult extends LTIResult {
    private $exception;
    private $withTrace = false;

    public function __construct(\Throwable $e, bool $withTrace = false) {
        $this->exception = $e;
        $this->withTrace = $withTrace;
    }

    protected function buildTraceNode(
        SimpleXMLElement $node,
        string $nodeName,
        array $trace
    ): void {
        if (!$this->withTrace) {
            return;
        }
        $pTrace = [];
        foreach ($trace as $frame) {
            unset($frame['args']);
            $pTrace[] = $frame;
            if (isset($frame['class']) && ($frame['class'] === LTI::class)) {
                break;
            }
        }
        if (!empty($pTrace)) {
            $this->buildNode($node, $nodeName, $pTrace);
        }
    }

    protected function buildPreviousExceptionNode(SimpleXMLElement $node, \Throwable $e) {
        self::addTextChild($node, 'type', get_class($e));
        self::addTextChild($node, 'message', $e->getMessage());
        self::addTextChild($node, 'code', $e->getCode());
        self::addTextChild($node, 'file', $e->getFile());
        self::addTextChild($node, 'line', $e->getLine());
        $this->buildTraceNode($node, 'trace', $e->getTrace());

        if (($pe = $e->getPrevious()) !== null) {
            $this->buildPreviousExceptionNode($node->addChild('previous'), $pe);
        }
    }

    protected function getStatus(): string {
        return 'error';
    }

    protected function buildContent(SimpleXMLElement $simpleXml, bool $authenticated): void {
        if (!$authenticated) {
            // Do not disclose any internals (messages of unexpected exceptions, file paths,
            // stack traces) to unauthenticated requests.
            if ($this->exception instanceof LTIError) {
                self::addTextChild($simpleXml, 'error', $this->exception->getCode());
                self::addTextChild($simpleXml, 'error_message', $this->exception->getMessage());
            } else {
                self::addTextChild($simpleXml, 'error', LTIError::UNKNOWN_ERROR);
                self::addTextChild($simpleXml, 'error_message', 'An internal error occurred.');
            }
            return;
        }

        $code = $this->exception->getCode();
        if ($code === 0) {
            $code = LTIError::UNKNOWN_ERROR;
        } elseif (!$this->exception instanceof LTIError) {
            $code = 'E'.$code;
        }
        self::addTextChild($simpleXml, 'error', $code);
        self::addTextChild($simpleXml, 'error_message', $this->exception->getMessage());
        if (!$this->exception instanceof LTIError) {
            self::addTextChild($simpleXml, 'error_type', get_class($this->exception));
            self::addTextChild($simpleXml, 'error_file', $this->exception->getFile());
            self::addTextChild($simpleXml, 'error_line', $this->exception->getLine());
        } else if (!empty($this->exception->getContext())) {
            $this->buildNode($simpleXml, 'error_context', $this->exception->getContext());
        }
        $this->buildTraceNode($simpleXml, 'error_trace', $this->exception->getTrace());

        if (($pe = $this->exception->getPrevious()) !== null) {
            $this->buildPreviousExceptionNode($simpleXml->addChild('error_previous'), $pe);
        }
    }
}
