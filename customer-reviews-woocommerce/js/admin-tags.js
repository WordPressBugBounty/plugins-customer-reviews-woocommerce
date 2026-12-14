jQuery(document).ready(function() {
  jQuery("#cr_tags_meta_box > .inside > .cr-tags > select.cr_tags").select2({
    dropdownParent: jQuery(document.body),
    tags: true,
    tokenSeparators: [',', ' '],
    width: '100%'
  });
});
