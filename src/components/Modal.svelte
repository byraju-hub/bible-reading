<script>
  let { label, onclose, tone = '', children } = $props();
  const open = (node) => {
    node.showModal();
    return () => node.close();
  };
</script>

<dialog class="pop-dialog {tone}" aria-label={label} {@attach open} oncancel={(e) => { e.preventDefault(); onclose(); }}>
  {@render children()}
</dialog>
