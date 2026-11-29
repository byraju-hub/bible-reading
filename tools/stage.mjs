// 빌드 결과 + 서버 파일 + 본문 → build/br (cafe24 ~/www/br 에 그대로 올리는 모양)
import { cpSync, rmSync, mkdirSync, existsSync } from 'node:fs';

const out = 'build/br';
const keep = existsSync(`${out}/api/config.php`);
if (keep) cpSync(`${out}/api/config.php`, 'build/config.keep.php');
rmSync(out, { recursive: true, force: true });
mkdirSync(out, { recursive: true });
cpSync('dist', out, { recursive: true });
cpSync('server', out, {
  recursive: true,
  filter: (s) => !/[\/](config\.php|sessions)$/.test(s),
});
// 캐릭터 그림(characters/, git 제외)이 있으면 서버 자료로 함께 올린다
if (existsSync('characters')) cpSync('characters', `${out}/data/characters`, { recursive: true });
if (keep) {
  cpSync('build/config.keep.php', `${out}/api/config.php`);
  rmSync('build/config.keep.php');
}
console.log(`→ ${out}`);
