<div class="alert alert-info">
  <p><strong>{$update_title|escape:'html':'UTF-8'}</strong></p>
  <form method="post" action="{$update_action|escape:'html':'UTF-8'}" style="margin-top:8px">
    {if $update_button}
      <button type="submit" name="{$update_submit|escape:'html':'UTF-8'}" value="1" class="btn btn-primary">{$update_button|escape:'html':'UTF-8'}</button>
    {/if}
    <a class="btn btn-default btn-outline-secondary" href="{$update_page|escape:'html':'UTF-8'}" target="_blank" rel="noopener">{$update_news|escape:'html':'UTF-8'}</a>
  </form>
</div>
