{foreach from=$smartbanner_options key=name item=value}
<meta name="smartbanner:{$name|escape:'html':'UTF-8'}" content="{$value|escape:'html':'UTF-8'}">
{/foreach}
