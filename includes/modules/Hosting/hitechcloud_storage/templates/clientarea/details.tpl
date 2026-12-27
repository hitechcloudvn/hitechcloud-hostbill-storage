{* HiTechCloud reseller module — client service view. Everything printed is escaped; every POST carries {$security_token}. *}
<div class="hitechcloud-service">
  {if $hc_account}
  <table class="table table-condensed">
    <tr><th style="width:35%">{$lang.status|default:'Status'}</th><td>{$hc_account.status|escape}</td></tr>
    {if $hc_account.domain}<tr><th>{$lang.domain|default:'Domain'}</th><td>{$hc_account.domain|escape}</td></tr>{/if}
    <tr><th>{$lang.nextdue|default:'Next due'}</th><td>{$hc_account.next_due|escape}</td></tr>
    <tr><th>{$lang.bcycle|default:'Billing cycle'}</th><td>{$hc_account.billingcycle|escape}</td></tr>
  </table>
  {/if}
  {if $hc.hc_error}<div class="alert alert-warning">{$hc.hc_error|escape}</div>{/if}
  {if $hc.hc_result}
  <div class="alert {if $hc.hc_result.ok}alert-success{else}alert-danger{/if}">
    {$hc.hc_result.message|escape}
    {if $hc.hc_result.redirect}<br /><a href="{$hc.hc_result.redirect|escape}" target="_blank" rel="noopener noreferrer">Open</a>{/if}
    {foreach from=$hc.hc_result.data key=k item=v}<br /><strong>{$k|escape}:</strong> <code style="word-break:break-all;white-space:pre-wrap">{$v|escape}</code>{/foreach}
  </div>
  {/if}
  {foreach from=$hc.hc_sections item=section}
  <h4 style="text-transform:capitalize">{$section.title|escape}</h4>
  <table class="table table-condensed table-striped">
    {foreach from=$section.rows item=row}<tr><th style="width:35%;text-transform:capitalize">{$row[0]|escape}</th><td style="word-break:break-word">{$row[1]|escape}</td></tr>{/foreach}
  </table>
  {/foreach}
  {if $hc.hc_actions}
  <h4>{if $hc.hc_lang == 'vi'}Thao tác{else}Actions{/if}</h4>
  {foreach from=$hc.hc_actions item=a}
  <form method="post" action="" class="form-inline" style="display:inline-block;margin:0 6px 8px 0"{if $a.confirm} onsubmit="return confirm('{$a.label|escape:'javascript'}?');"{/if}>
    <input type="hidden" name="security_token" value="{$security_token}" />
    <input type="hidden" name="hc_action" value="{$a.key|escape}" />
    {foreach from=$a.inputs item=f}<input type="{if $f.type == 'password'}password{else}text{/if}" name="hc_{$f.name|escape}" class="form-control input-sm" placeholder="{$f.label|escape}" />{/foreach}
    <button type="submit" class="btn btn-default btn-sm">{$a.label|escape}</button>
  </form>
  {/foreach}
  {/if}
</div>
