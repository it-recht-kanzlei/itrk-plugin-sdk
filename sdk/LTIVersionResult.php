<?php
/*
 * Please do NOT edit this class to ensure that the code remains executable.
 */

namespace ITRechtKanzlei\LegalText\Sdk;

use SimpleXMLElement;

/**
 * The response class for the GetVersion call.
 *
 * This class can collect some additional information about its environment that
 * can be used for debugging and troubleshooting issues.
 */
class LTIVersionResult extends LTIResult {
    private $systemPlugins = [];

    protected function buildContent(SimpleXMLElement $simpleXml, bool $authenticated): void {
        // The plugins are information about the system.
        if (!$authenticated) {
            return;
        }
        if (!empty($this->systemPlugins)) {
            $plugins = $simpleXml->addChild('meta_system_plugins');
            foreach ($this->systemPlugins as $plugin) {
                $this->buildNode($plugins, 'plugin', $plugin);
            }
        }
    }

    /**
     * @deprecated The list of Apache modules is no longer part of the response. Calling this
     *             method has no effect. It will be removed in a future version of the SDK.
     * @param bool $include
     * @return self
     */
    public function includeApacheModules(bool $include): self {
        return $this;
    }

    /**
     * Adds a list of third party plugins to the response to help with
     * troubleshooting problematic interactions between those plugins.
     *
     * @param string $pluginName
     * @param string $version
     * @return self
     */
    public function addPluginInfo(string $pluginName, string $version): self {
        $this->systemPlugins[] = [
            'name'    => $pluginName,
            'version' => $version,
        ];
        return $this;
    }
}
