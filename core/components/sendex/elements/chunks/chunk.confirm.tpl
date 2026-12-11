<div class="sendex-widget" data-sendex-widget data-sendex-newsletter-id="[[+id]]">
    <p>
        [[%sendex_confirm_intro?name=`[[+name]]`]]
        <small>[[+description]]</small>
    </p>

    <p class="sendex-message [[+class]]" data-sendex-message><b>[[+message]]</b></p>

    <form action="" method="post" data-sendex-form>
        <input type="hidden" name="sx_action" value="confirm">
        <input type="hidden" name="newsletter_id" value="[[+id]]">
        [[+widget_key:notempty=`<input type="hidden" name="sendex_widget_key" value="[[+widget_key]]">`]]
        [[+csrf_token:notempty=`<input type="hidden" name="sendex_csrf" value="[[+csrf_token]]">`]]

        <input type="hidden" name="hash" value="[[+hash]]">

        <button type="submit">[[%sendex_btn_confirm]]</button>
    </form>
</div>
