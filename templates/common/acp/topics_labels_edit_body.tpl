<h1>{ADMIN_TITLE}</h1>
<p>{ADMIN_TITLE_EXPLAIN}</p>

<form name="topic_label" action="{S_TITLE_ACTION}" method="post">
<table class="forumline">
<tr><th colspan="2">{L_ADD_NEW_TOPIC_LABEL}</th></tr>
<tr>
	<td class="row1" width="30%"><span class="genmed"><strong>{L_LABEL_EXAMPLE}</strong><br /><span class="gensmall">{L_LABEL_EXAMPLE_EXPLAIN}</span></span></td>
	<td class="row2"><div id="label_example">&nbsp;</div></td>
</tr>
<tr>
	<td class="row1"><span class="genmed"><strong>{L_LABEL_NAME}</strong><br /><span class="gensmall">{L_LABEL_NAME_EXPLAIN}</span></span></td>
	<td class="row2"><input class="post" type="text" id="label_name" name="label_name" size="35" maxlength="255" value="{LABEL_NAME}" /></td>
</tr>
<tr>
	<td class="row1"><span class="genmed"><strong>{L_LABEL_CODE}</strong></span><br /><span class="gensmall">{L_LABEL_CODE_EXPLAIN}</span></td>
	<td class="row2"><input class="post" type="text" id="label_code" name="label_code" size="35" maxlength="255" value="{LABEL_CODE}" /></td>
</tr>
<tr>
	<td class="row1"><span class="genmed"><strong>{L_LABEL_CODE_SWITCH}</strong></span><br /><span class="gensmall">{L_LABEL_CODE_SWITCH_EXPLAIN}</span></td>
	<td class="row2"><div class="post"><input type="radio" name="label_code_switch" value="0" {LABEL_CODE_SW_PT}/>&nbsp;{L_LABEL_CODE_SWITCH_PT}&nbsp;&nbsp;&nbsp;<input type="radio" name="label_code_switch" value="1" {LABEL_CODE_SW_BBC}/>&nbsp;{L_LABEL_CODE_SWITCH_BBC}&nbsp;&nbsp;&nbsp;<input type="radio" name="label_code_switch" value="2" {LABEL_CODE_SW_HTML}/>&nbsp;{L_LABEL_CODE_SWITCH_HTML}&nbsp;&nbsp;&nbsp;<input type="radio" name="label_code_switch" value="3" {LABEL_CODE_SW_BBC_HTML}/>&nbsp;{L_LABEL_CODE_SWITCH_BBC_HTML}</div></td>
</tr>
<tr>
	<td class="row1"><span class="genmed"><strong>{L_LABEL_BG_COLOR}</strong></span><br /><span class="gensmall">{L_LABEL_BG_COLOR_EXPLAIN}</span></td>
	<td class="row2"><input class="post" type="text" id="label_bg_color" name="label_bg_color" size="15" maxlength="255" value="{LABEL_BG_COLOR}" />&nbsp;<input type="color" id="label_bg_color_picker" value="#000000" style="vertical-align: middle; width: 40px; height: 26px; padding: 0;" />&nbsp;<a href="#" id="label_bg_color_clear" class="gensmall">&times;</a></td>
</tr>
<tr>
	<td class="row1"><span class="genmed"><strong>{L_LABEL_TEXT_COLOR}</strong></span><br /><span class="gensmall">{L_LABEL_TEXT_COLOR_EXPLAIN}</span></td>
	<td class="row2"><input class="post" type="text" id="label_text_color" name="label_text_color" size="15" maxlength="255" value="{LABEL_TEXT_COLOR}" />&nbsp;<input type="color" id="label_text_color_picker" value="#000000" style="vertical-align: middle; width: 40px; height: 26px; padding: 0;" />&nbsp;<a href="#" id="label_text_color_clear" class="gensmall">&times;</a></td>
</tr>
<tr>
	<td class="row1"><span class="genmed"><strong>{L_LABEL_ICON}</strong></span><br /><span class="gensmall">{L_LABEL_ICON_EXPLAIN}</span></td>
	<td class="row2"><input class="post" type="text" id="label_icon" name="label_icon" size="15" maxlength="255" value="{LABEL_ICON}" /></td>
</tr>
<tr>
	<td class="row1"><span class="genmed"><strong>{L_LABEL_AUTH_INFO}</strong></span><br /><span class="gensmall">{L_LABEL_AUTH_INFO_EXPLAIN}</span></td>
	<td class="row2"><div class="post"><input type="checkbox" name="admin_auth" {ADMIN_CHECKED}/>&nbsp;{L_LABEL_AUTH_ADMIN}<br /><input type="checkbox" name="mod_auth" {MOD_CHECKED}/>&nbsp;{L_LABEL_AUTH_MOD}<br /><input type="checkbox" name="poster_auth" {POSTER_CHECKED}/>&nbsp;{L_LABEL_AUTH_TOPIC_POSTER}</div></td>
</tr>
<tr>
	<td class="row1"><span class="genmed"><strong>{L_DATE_FORMAT}</strong></span><br /><span class="gensmall">{L_DATE_FORMAT_EXPLAIN}</span></td>
	<td class="row2"><!-- <input class="post" type="text" name="date_format" size="15" maxlength="255" value="{DATE_FORMAT}" /> -->{DATE_FORMAT}</td>
</tr>
<tr><td class="cat tdalignc" colspan="2"><input type="submit" name="submit" value="{L_SUBMIT}" class="mainoption" />&nbsp;&nbsp;<input type="reset" value="{L_RESET}" class="liteoption" /></td></tr>
</table>
{S_HIDDEN_FIELDS}
</form>

<script type="text/javascript" src="{FULL_SITE_PATH}{T_COMMON_TPL_PATH}js/fa_icon_picker.js"></script>
<script type="text/javascript">
// <![CDATA[

var label_example = '';
var label_code = '';
var label_bg_color = '';
var label_text_color = '';
var label_icon = '';
var label_icon_compiled = '';

$('#label_code').change(function() { label_example_update(); });
$('#label_bg_color').change(function() { label_example_update(); });
$('#label_text_color').change(function() { label_example_update(); });
$('#label_icon').change(function() { label_example_update(); });

function label_example_update()
{
	label_code = $('#label_code').val();
	label_bg_color = $('#label_bg_color').val();
	label_text_color = $('#label_text_color').val();
	label_icon = $('#label_icon').val();
	label_icon_compiled = '';
	if (label_icon != '')
	{
		label_icon_compiled = '<i class="fa ' + $('<div>').text(label_icon).html() + '"></i>&nbsp;';
	}
	$('#label_example').html('<span class="label" style="color: ' + label_text_color + '; background-color: ' + label_bg_color + ';">' + label_icon_compiled + label_code + '</span>');
}

function color_picker_bind(id)
{
	var $t = $('#' + id), $p = $('#' + id + '_picker');
	if (/^#[0-9a-fA-F]{6}$/.test($t.val())) { $p.val($t.val()); }
	$p.on('input change', function () { $t.val($p.val()).trigger('change'); });
	$t.on('input', function () { if (/^#[0-9a-fA-F]{6}$/.test($t.val())) { $p.val($t.val()); } });
	$('#' + id + '_clear').on('click', function (e) { e.preventDefault(); $t.val('').trigger('change'); });
}

color_picker_bind('label_bg_color');
color_picker_bind('label_text_color');
fa_icon_picker_init('label_icon', label_example_update);
label_example_update();
// ]]>
</script>
