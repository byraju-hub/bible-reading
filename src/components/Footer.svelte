<script>
  import { app } from '../lib/state.svelte.js';
  // 로그인 화면처럼 본문을 보여주지 않는 곳에서는 본문 출처를 숨긴다
  let { bible = true } = $props();
  // 고쳐서 운영할 때는 자신의 저장소 주소로 바꾼다(AGPL 소스 안내)
  const LICENSE = 'https://github.com/byraju-hub/bible-reading/blob/main/LICENSE';
</script>

<footer class="copy">
  {#if bible && app.bible.versions.length}
    <p><span>본문</span>{#each app.bible.versions as v (v.code)}{' · '}<span>{v.credit}</span>{/each}</p>
  {/if}
  <p>ⓒ 2026 byraju with Claude. Licensed under <a href={LICENSE} target="_blank" rel="noopener">AGPL-3.0</a></p>
</footer>
