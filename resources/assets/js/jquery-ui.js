import 'jquery-ui/dist/jquery-ui';

// Preserve jQuery UI's tooltip before Bootstrap installs its own implementation.
jQuery.fn.uitooltip = jQuery.fn.tooltip;
