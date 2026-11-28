{{--
  Shows the server's message when an AJAX request is refused, instead of failing
  silently. Include it after jQuery on storefront pages.
--}}
<script>
  $(document).ajaxError(function (event, xhr) {
    var r = xhr.responseJSON || {};
    if (xhr.status == 422 && r.errors) {
      alert(Object.values(r.errors)[0][0]);
    } else if (xhr.status == 419) {
      alert('This page has expired. It will reload, then try again.');
      location.reload();
    } else if (xhr.status == 429) {
      alert('Too many attempts. Please wait a minute and try again.');
    } else if (xhr.status >= 500) {
      alert('Something went wrong. Please try again.');
    }
  });
</script>
