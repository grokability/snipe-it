import jQuery from 'jquery';
import moment from 'moment';
import select2 from 'select2';
import SignaturePad from 'signature_pad';
import List from 'list.js';
import ClipboardJS from 'clipboard';
import confetti from 'canvas-confetti';

// Legacy plugins and inline page scripts share this single jQuery instance.
window.jQuery = window.$ = jQuery;
// eonasdan-bootstrap-datetimepicker (BS3) needs moment on window before it loads
window.moment = moment;
window.SignaturePad = SignaturePad;
window.List = List;
window.ClipboardJS = ClipboardJS;
window.confetti = confetti;
select2(window, jQuery);
