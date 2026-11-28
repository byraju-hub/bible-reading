<script>
  import { prefs, savePrefs, compareVersions } from '../lib/state.svelte.js';
</script>

<div class="seg compare" role="group" aria-label="대조 역본">
  {#each [{ code: 'none', name: '대조 없음' }, ...compareVersions()] as v (v.code)}
    <button class:on={prefs().compare === v.code} aria-pressed={prefs().compare === v.code}
      onclick={() => savePrefs({ compare: v.code })}>{v.name}</button>
  {/each}
</div>
