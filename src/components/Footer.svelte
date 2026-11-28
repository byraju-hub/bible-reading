<script>
  import { app } from '../lib/state.svelte.js';
  const SOURCE = 'https://github.com/byraju-hub/bible-reading';
</script>

<footer class="copy">
  {#if app.bible.versions.length}
    <p><span>본문</span>{#each app.bible.versions as v (v.code)}{' · '}<span>{v.credit}</span>{/each}</p>
  {/if}
  <p>ⓒ 2026 byraju with Claude. All Rights Reserved.</p>
  <p>프로그램 <a href={SOURCE} target="_blank" rel="noopener">bible-reading</a> · GNU AGPL-3.0</p>
</footer>
