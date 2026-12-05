<?php

/**
 * Upgrade stock 1.x form chunks that lack the CSRF field (#166).
 *
 * BUILD_CHUNK_UPDATE is false so custom chunks are never overwritten by the
 * transport. On upgrade this helper replaces a stock chunk only when its
 * content still matches one of the known pre-CSRF stock variants; customized
 * chunks get a warning.
 */
class sxStockChunkUpgrade
{
    /** @var array<string,string> chunk name => source file basename */
    private static $files = array(
        'tpl.Sendex.subscribe.auth'  => 'subscribe.auth',
        'tpl.Sendex.subscribe.guest' => 'subscribe.guest',
        'tpl.Sendex.unsubscribe'     => 'unsubscribe',
    );

    /**
     * Known pre-CSRF stock variants, newest first.
     * [0] 1.1.4-era plain form (0bb1353), [1] AJAX widget with newsletter_id/widget_key (b47113b),
     * [2] initial AJAX widget (d5ac4e2), [3] oldest form-wrapping variant (ab03846).
     *
     * @var array<string,array<int,string>>
     */
    private static $legacy = array(
        'tpl.Sendex.subscribe.auth' => array(
            <<<'HTML'
<p>
    [[%sendex_subscribe_intro?name=`[[+name]]`]]
    <small>[[+description]]</small>
</p>

<p class="[[+class]]"><b>[[+message]]</b></p>

<form action="" method="post">
    <input type="hidden" name="sx_action" value="subscribe">

    <button type="submit">[[%sendex_btn_subscribe]]</button>
</form>
HTML
            ,
            <<<'HTML'
<div class="sendex-widget" data-sendex-widget data-sendex-newsletter-id="[[+id]]">
    <p>
        [[%sendex_subscribe_intro?name=`[[+name]]`]]
        <small>[[+description]]</small>
    </p>

    <p class="sendex-message [[+class]]" data-sendex-message><b>[[+message]]</b></p>

    <form action="" method="post" data-sendex-form>
        <input type="hidden" name="sx_action" value="subscribe">
        <input type="hidden" name="newsletter_id" value="[[+id]]">
        [[+widget_key:notempty=`<input type="hidden" name="sendex_widget_key" value="[[+widget_key]]">`]]

        <button type="submit">[[%sendex_btn_subscribe]]</button>
    </form>
</div>
HTML
            ,
            <<<'HTML'
<div class="sendex-widget" data-sendex-widget>
    <p>
        [[%sendex_subscribe_intro?name=`[[+name]]`]]
        <small>[[+description]]</small>
    </p>

    <p class="sendex-message [[+class]]" data-sendex-message><b>[[+message]]</b></p>

    <form action="" method="post" data-sendex-form>
        <input type="hidden" name="sx_action" value="subscribe">

        <button type="submit">[[%sendex_btn_subscribe]]</button>
    </form>
</div>
HTML
            ,
            <<<'HTML'
<form action="" method="post">
	<p>
		[[%sendex_subscribe_intro?name=`[[+name]]`]]
		<small>[[+description]]</small>
	</p>

	<input type="hidden" name="sx_action" value="subscribe">
	<button type="submit">[[%sendex_btn_subscribe]]</button>

	[[+message]]
</form>
HTML
            ,
        ),
        'tpl.Sendex.subscribe.guest' => array(
            <<<'HTML'
<p>
    [[%sendex_subscribe_intro?name=`[[+name]]`]]
    <small>[[+description]]</small>
</p>

<p class="[[+class]]"><b>[[+message]]</b></p>

<form action="" method="post">
    <input type="hidden" name="sx_action" value="subscribe">

    <input type="email" name="email" value="" placeholder="Email">

    <button type="submit">[[%sendex_btn_subscribe]]</button>
</form>
HTML
            ,
            <<<'HTML'
<div class="sendex-widget" data-sendex-widget data-sendex-newsletter-id="[[+id]]">
    <p>
        [[%sendex_subscribe_intro?name=`[[+name]]`]]
        <small>[[+description]]</small>
    </p>

    <p class="sendex-message [[+class]]" data-sendex-message><b>[[+message]]</b></p>

    <form action="" method="post" data-sendex-form>
        <input type="hidden" name="sx_action" value="subscribe">
        <input type="hidden" name="newsletter_id" value="[[+id]]">
        [[+widget_key:notempty=`<input type="hidden" name="sendex_widget_key" value="[[+widget_key]]">`]]

        <input type="email" name="email" value="" placeholder="Email" required>

        <button type="submit">[[%sendex_btn_subscribe]]</button>
    </form>
</div>
HTML
            ,
            <<<'HTML'
<div class="sendex-widget" data-sendex-widget>
    <p>
        [[%sendex_subscribe_intro?name=`[[+name]]`]]
        <small>[[+description]]</small>
    </p>

    <p class="sendex-message [[+class]]" data-sendex-message><b>[[+message]]</b></p>

    <form action="" method="post" data-sendex-form>
        <input type="hidden" name="sx_action" value="subscribe">

        <input type="email" name="email" value="" placeholder="Email" required>

        <button type="submit">[[%sendex_btn_subscribe]]</button>
    </form>
</div>
HTML
            ,
            <<<'HTML'
<form action="" method="post">
	<p>
		[[%sendex_subscribe_intro?name=`[[+name]]`]]
		<small>[[+description]]</small>
	</p>
	<input type="textfield" name="email" value="" placeholder="Email">

	<input type="hidden" name="sx_action" value="subscribe">
	<button type="submit">[[%sendex_btn_subscribe]]</button>

	[[+message]]
</form>
HTML
            ,
        ),
        'tpl.Sendex.unsubscribe' => array(
            <<<'HTML'
<p>
    [[%sendex_unsubscribe_intro?name=`[[+name]]`]]
    <small>[[+description]]</small>
</p>

<p class="[[+class]]"><b>[[+message]]</b></p>

<form action="" method="post">
    <input type="hidden" name="sx_action" value="unsubscribe">

    <input type="hidden" name="code" value="[[+code]]">

    <button type="submit">[[%sendex_btn_unsubscribe]]</button>
</form>
HTML
            ,
            <<<'HTML'
<div class="sendex-widget" data-sendex-widget data-sendex-newsletter-id="[[+id]]">
    <p>
        [[%sendex_unsubscribe_intro?name=`[[+name]]`]]
        <small>[[+description]]</small>
    </p>

    <p class="sendex-message [[+class]]" data-sendex-message><b>[[+message]]</b></p>

    <form action="" method="post" data-sendex-form>
        <input type="hidden" name="sx_action" value="unsubscribe">
        <input type="hidden" name="newsletter_id" value="[[+id]]">
        [[+widget_key:notempty=`<input type="hidden" name="sendex_widget_key" value="[[+widget_key]]">`]]

        <input type="hidden" name="code" value="[[+code]]">

        <button type="submit">[[%sendex_btn_unsubscribe]]</button>
    </form>
</div>
HTML
            ,
            <<<'HTML'
<div class="sendex-widget" data-sendex-widget>
    <p>
        [[%sendex_unsubscribe_intro?name=`[[+name]]`]]
        <small>[[+description]]</small>
    </p>

    <p class="sendex-message [[+class]]" data-sendex-message><b>[[+message]]</b></p>

    <form action="" method="post" data-sendex-form>
        <input type="hidden" name="sx_action" value="unsubscribe">

        <input type="hidden" name="code" value="[[+code]]">

        <button type="submit">[[%sendex_btn_unsubscribe]]</button>
    </form>
</div>
HTML
            ,
            <<<'HTML'
<form action="" method="post">
	<p>
		[[%sendex_unsubscribe_intro?name=`[[+name]]`]]
		<small>[[+description]]</small>
	</p>
	<input type="hidden" name="code" value="[[+code]]">

	<input type="hidden" name="sx_action" value="unsubscribe">
	<button type="submit">[[%sendex_btn_unsubscribe]]</button>

	[[+message]]
</form>
HTML
            ,
        ),
    );

    /**
     * @param object $modx
     * @param string $componentPath
     * @return array{upgraded:array<int,string>,warnings:array<int,string>,errors:array<int,string>}
     */
    public static function run($modx, $componentPath)
    {
        $result = array(
            'upgraded' => array(),
            'warnings' => array(),
            'errors'   => array(),
        );

        foreach (self::$files as $name => $file) {
            $chunk = $modx->getObject('modChunk', array('name' => $name));
            if (!$chunk) {
                continue;
            }

            $content = (string) $chunk->get('snippet');
            if (strpos($content, 'sendex_csrf') !== false) {
                continue;
            }

            $path = rtrim($componentPath, '/') . '/elements/chunks/chunk.' . $file . '.tpl';
            if (!is_readable($path)) {
                $result['errors'][] = $name;
                self::log($modx, modX::LOG_LEVEL_ERROR, '[Sendex] Cannot read packaged chunk for upgrade: ' . $path);
                continue;
            }

            if (!self::isLegacy($content, self::$legacy[$name])) {
                $result['warnings'][] = $name;
                self::log(
                    $modx,
                    modX::LOG_LEVEL_WARN,
                    '[Sendex] Chunk ' . $name . ' was customized and lacks sendex_csrf; '
                    . 'add the hidden CSRF field or disable sendex_csrf_protect (#166).'
                );
                continue;
            }

            $current = (string) file_get_contents($path);
            $chunk->set('snippet', $current);
            if (!$chunk->save()) {
                $result['errors'][] = $name;
                self::log($modx, modX::LOG_LEVEL_ERROR, '[Sendex] Failed to save upgraded chunk ' . $name . ' (#166).');
                continue;
            }

            $result['upgraded'][] = $name;
            self::log(
                $modx,
                modX::LOG_LEVEL_INFO,
                '[Sendex] Upgraded stock chunk ' . $name . ' to include the CSRF field (#166).'
            );
        }

        if ($result['upgraded'] && isset($modx->cacheManager)) {
            $modx->cacheManager->refresh(array('chunks' => array()));
        }

        return $result;
    }

    /**
     * @param string $content
     * @param array<int,string> $variants
     * @return bool
     */
    private static function isLegacy($content, array $variants)
    {
        $normalized = self::normalize($content);
        foreach ($variants as $variant) {
            if ($normalized === self::normalize($variant)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param string $text
     * @return string
     */
    private static function normalize($text)
    {
        return preg_replace('/\s+/', '', (string) $text);
    }

    /**
     * @param object $modx
     * @param mixed $level
     * @param string $message
     */
    private static function log($modx, $level, $message)
    {
        $modx->log($level, $message);
    }
}
