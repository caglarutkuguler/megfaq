{**
 * Product FAQ and Customer Questions
 *
 * The FAQ block under a product.
 *
 * Every question and answer is in the markup from the first byte. The accordion
 * is a <details> element, so the text is present, selectable and findable with
 * the browser's own search whether or not any JavaScript runs - and a crawler or
 * an answer engine reading the served HTML gets the whole thing.
 *
 * No FAQPage structured data, deliberately: Google stopped showing FAQ rich
 * results in May 2026. The content is the point; the markup was only ever a way
 * of asking for a box that no longer exists.
 *
 * @author    MEG Venture <info@megventure.com>
 * @copyright 2019-2026 MEG Venture & Consulting Ltd.
 * @license   https://opensource.org/licenses/MIT MIT License
 *}
<section class="megfaq" id="megfaq">

    {if $mf_notice}
        <p class="megfaq__notice" role="status">{$mf_notice|escape:'html':'UTF-8'}</p>
    {/if}

    {if $mf_entries}
        <h2 class="megfaq__heading">{l s='Questions and answers' mod='megfaq'}</h2>

        <div class="megfaq__list">
            {foreach from=$mf_entries item=entry name=faq}
                <details class="megfaq__item{if $entry.is_global} megfaq__item--shared{/if}"
                         id="megfaq-{$entry.id|intval}"
                         {if $mf_open_first && $smarty.foreach.faq.first} open{/if}>
                    {* Escaped once already, in MegFaq::presentEntries(). See the note on
                       MegFaq::escape() - escaping again here double-encodes every & and
                       prints the nl2br <br /> as visible text. *}
                    <summary class="megfaq__q">{$entry.question nofilter}</summary>
                    <div class="megfaq__a">{$entry.answer nofilter}</div>
                </details>
            {/foreach}
        </div>
    {/if}

    {if $mf_can_ask}
        <div class="megfaq__ask">
            <h3 class="megfaq__ask-heading">
                {if $mf_entries}
                    {l s='Still not sure? Ask us' mod='megfaq'}
                {else}
                    {l s='Have a question about this product?' mod='megfaq'}
                {/if}
            </h3>
            <p class="megfaq__ask-lead">
                {l s='We answer here on this page, so the next person with your question finds it too.' mod='megfaq'}
            </p>

            {* Theme form classes; views/js/front.js checks each field before sending and
               shows the message under it. Name and e-mail of a signed-in customer are
               filled in by the browser from prestashop.customer, so this cacheable
               product block carries no personal data. *}
            <form method="post" action="{$mf_ask_url|escape:'html':'UTF-8'}" class="megfaq__form" novalidate
                  data-msg-required="{l s='This field is required.' mod='megfaq'}"
                  data-msg-email="{l s='Please enter a valid e-mail address.' mod='megfaq'}"
                  data-msg-consent="{l s='Please tick this box to continue.' mod='megfaq'}"
                  data-msg-sending="{l s='Sending...' mod='megfaq'}">
                <input type="hidden" name="id_product" value="{$mf_id_product|intval}">
                <input type="hidden" name="token" value="{$mf_ask_token|escape:'html':'UTF-8'}">

                {* Not display:none - some bots skip hidden inputs. Off-screen and
                   out of the tab order is invisible to a person and present to a
                   script. *}
                <p class="megfaq__hp" aria-hidden="true">
                    <label for="mf_website">{l s='Leave this field empty' mod='megfaq'}</label>
                    <input type="text" id="mf_website" name="mf_website" value="" tabindex="-1" autocomplete="off">
                </p>

                <div class="megfaq__row form-group">
                    <label class="form-control-label form-label" for="mf_name">{l s='Your name' mod='megfaq'} <span class="megfaq__req" aria-hidden="true">*</span></label>
                    <input class="form-control" type="text" id="mf_name" name="mf_name" required
                           maxlength="60" autocomplete="name" data-fc-prefill="name">
                </div>

                <div class="megfaq__row form-group">
                    <label class="form-control-label form-label" for="mf_email">{l s='Your e-mail' mod='megfaq'} <span class="megfaq__req" aria-hidden="true">*</span></label>
                    <input class="form-control" type="email" id="mf_email" name="mf_email" required
                           maxlength="128" inputmode="email" autocomplete="email" autocapitalize="off" spellcheck="false"
                           data-fc-prefill="email" aria-describedby="mf_email_help">
                    <small class="form-text" id="mf_email_help">{l s='Only used to let you know when we answer. It is never shown on the page.' mod='megfaq'}</small>
                </div>

                <div class="megfaq__row form-group">
                    <label class="form-control-label form-label" for="mf_question">{l s='Your question' mod='megfaq'} <span class="megfaq__req" aria-hidden="true">*</span></label>
                    <textarea class="form-control" id="mf_question" name="mf_question" rows="3" required maxlength="500"></textarea>
                </div>

                {if $mf_consent}
                    <div class="megfaq__consent form-check">
                        <input class="form-check-input" type="checkbox" id="mf_consent" name="mf_consent" value="1" required>
                        <label class="form-check-label" for="mf_consent">
                            {l s='I have read and accept' mod='megfaq'}
                            <a href="{$mf_consent.url|escape:'html':'UTF-8'}" target="_blank" rel="noopener">
                                {$mf_consent.text|escape:'html':'UTF-8'}
                            </a>
                            <span class="megfaq__req" aria-hidden="true">*</span>
                        </label>
                    </div>
                {/if}

                <button type="submit" class="btn btn-primary megfaq__submit">
                    {l s='Send my question' mod='megfaq'}
                </button>
            </form>
        </div>
    {/if}

    {if $mf_page_url && $mf_entries}
        <p class="megfaq__all">
            <a href="{$mf_page_url|escape:'html':'UTF-8'}">{l s='See all questions and answers' mod='megfaq'}</a>
        </p>
    {/if}

</section>
