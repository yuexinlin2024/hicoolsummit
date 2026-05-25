#!/usr/bin/env python3
"""
PRD Refine - 迭代完善 prd.json 的 User Stories
通过循环调用全新的 Claude Code 实例，评估并补充 prd.json 中遗漏的 US。
最多执行 5 次迭代。

用法: python scripts/prd_refine.py [prd_markdown_path]
  prd_markdown_path: PRD 需求文档路径（默认自动扫描 tasks/prd-*.md）
"""

import json
import shutil
import sys
import re as _re
import subprocess
import time
from pathlib import Path

MAX_ITERATIONS = 5
TIMEOUT_SECONDS = 10 * 60  # 每次迭代最多 10 分钟

SCRIPT_DIR = Path(__file__).parent.resolve()
PROJECT_ROOT = SCRIPT_DIR.parent
PRD_JSON = SCRIPT_DIR / "ralph" / "prd.json"


def find_prd_markdown() -> Path | None:
    """自动扫描 tasks/ 下的 prd-*.md 文件"""
    tasks_dir = PROJECT_ROOT / "tasks"
    if not tasks_dir.exists():
        return None
    candidates = sorted(tasks_dir.glob("prd-*.md"), key=lambda p: p.stat().st_mtime, reverse=True)
    return candidates[0] if candidates else None


def build_prompt(prd_md_path: Path, iteration: int) -> str:
    """构建发送给 CC 的 prompt（只传文件路径，让 CC 自己读取文件内容）"""
    return f"""你是一个 PRD 完整性审查专家。你的任务是对比 PRD 需求文档和当前的 prd.json，找出遗漏的 User Stories 并补充。

这是第 {iteration}/{MAX_ITERATIONS} 轮审查。

## 你需要读取的文件

1. PRD 需求文档: {prd_md_path}
2. 当前 prd.json: {PRD_JSON}

请先读取以上两个文件，然后开始审查。

## 审查规则

1. 仔细阅读 PRD 需求文档的每一个功能点、需求项、User Story
2. 逐一对照 prd.json 中已有的 userStories，检查是否有遗漏
3. 重点关注：
   - PRD 中明确提到但 prd.json 中没有对应 US 的功能
   - PRD 中的子功能被合并到一个过大的 US 中，需要拆分
   - 缺少必要的基础设施 US（如 schema、migration、配置等）
   - 缺少必要的集成/联调 US
4. 不要重复添加已有的 US
5. 新增的 US 必须符合 Ralph 的 story 大小规则：每个 story 必须能在一次迭代中完成
6. 新增 US 的 ID 必须延续现有编号（如已有 US-001 到 US-010，新增从 US-011 开始）
7. 新增 US 的 priority 必须正确反映依赖顺序
8. 每个 US 必须包含 "Typecheck passes" 作为 acceptance criteria
9. UI 相关的 US 必须包含 "Verify in browser using agent-browser"

## 输出要求

1. 先输出你的分析过程：列出 PRD 中的所有功能点，逐一检查是否已覆盖
2. 如果发现遗漏，直接修改 {PRD_JSON} 文件，将新 US 插入到合适的位置
3. 如果需要调整现有 US 的 priority 以适应新增 US 的依赖关系，也一并调整
4. 如果没有遗漏，输出 "COMPLETE: prd.json 已完整覆盖所有需求"
5. 最后输出一行摘要：本轮新增了多少个 US，或确认已完整

重要：如果 prd.json 已经完整，不要为了"有产出"而强行添加不必要的 US。
"""


def parse_stream_line(line: str) -> str | None:
    """解析 stream-json 的一行，返回要显示的文本（无则返回 None）"""
    try:
        obj = json.loads(line)
    except (json.JSONDecodeError, ValueError):
        return None

    msg_type = obj.get("type")

    if msg_type == "system" and obj.get("subtype") == "init":
        return f"[System] 模型: {obj.get('model', '?')}"

    if msg_type == "assistant":
        content = (obj.get("message", {}).get("content") or [{}])[0]
        name = content.get("name")
        if name:
            inp = content.get("input", {})
            if name in ("Read", "Write", "Edit"):
                fname = Path(inp.get("file_path", "")).name
                return f"[Tool] {name}: {fname}"
            if name == "Bash":
                cmd = inp.get("command", "")
                return f"[Tool] Bash: {cmd[:80]}"
            if name in ("Glob", "Grep"):
                return f"[Tool] {name}: {inp.get('pattern', '')}"
            return f"[Tool] {name}"
        text = content.get("text", "")
        if text and text != "(no content)":
            return f"[Assistant] {text[:200]}"

    if msg_type == "result":
        parts = [
            "",
            "=========== 迭代结果 ===========",
            f"状态: {obj.get('subtype', '?')}",
            f"耗时: {obj.get('duration_ms', 0)}ms",
            f"费用: ${obj.get('total_cost_usd', 0)}",
            "",
            obj.get("result", ""),
            "================================",
        ]
        return "\n".join(parts)

    return None


def _resolve_claude_cmd(prompt: str) -> list[str]:
    """
    构建 claude CLI 命令，绕过 Windows .cmd 包装的参数传递问题。
    直接调用 node + cli.js，避免 %* 破坏多行 prompt。
    """
    import re
    full = shutil.which("claude") or "claude"
    if full.lower().endswith((".cmd", ".bat")):
        try:
            content = Path(full).read_text(encoding="utf-8", errors="replace")
            m = re.search(r'node_modules[\\/].+?\.js', content)
            if m:
                cli_js = Path(full).parent / m.group(0)
                if cli_js.exists():
                    node = shutil.which("node") or "node"
                    return [node, str(cli_js),
                            "--print", "--dangerously-skip-permissions",
                            "--output-format", "stream-json", "--verbose",
                            "-p", prompt]
        except Exception:
            pass
    return [full, "--print", "--dangerously-skip-permissions",
            "--output-format", "stream-json", "--verbose",
            "-p", prompt]


def run_cc_instance(prompt: str, iteration: int) -> tuple[bool, str]:
    """
    调用一个全新的 Claude Code 实例。
    使用 --output-format stream-json --verbose 获取实时流式输出。
    返回: (是否成功, 最终结果文本)
    """
    cmd = _resolve_claude_cmd(prompt)

    print(f"\n{'='*60}")
    print(f"  第 {iteration}/{MAX_ITERATIONS} 轮审查")
    print(f"{'='*60}")

    try:
        process = subprocess.Popen(
            cmd,
            cwd=str(PROJECT_ROOT),
            stdout=subprocess.PIPE,
            stderr=subprocess.STDOUT,
            text=True,
            encoding="utf-8",
            errors="replace"
        )

        result_text = ""
        start = time.time()

        while True:
            line = process.stdout.readline()
            if line:
                display = parse_stream_line(line.strip())
                if display:
                    print(display)
                # 提取最终 result
                try:
                    obj = json.loads(line)
                    if obj.get("type") == "result":
                        result_text = obj.get("result", "")
                except (json.JSONDecodeError, ValueError):
                    pass

            if process.poll() is not None and not line:
                break

            if time.time() - start > TIMEOUT_SECONDS:
                print(f"\n⚠️  第 {iteration} 轮超时!")
                process.terminate()
                try:
                    process.wait(timeout=5)
                except subprocess.TimeoutExpired:
                    process.kill()
                return False, result_text

        return process.returncode == 0, result_text

    except Exception as e:
        print(f"\n❌ 错误: {e}")
        return False, str(e)


def _sanitize_json_text(raw: str) -> str:
    """修复 LLM 常见的 JSON 格式错误"""
    text = raw.lstrip("\ufeff")
    text = _re.sub(r",\s*([}\]])", r"\1", text)
    text = _re.sub(r'(?<=[:,\[\{])\s*[\u201c\u201d]', ' "', text)
    text = _re.sub(r'[\u201c\u201d]\s*(?=[:,\]\}])', '"', text)
    text = text.replace("\u201c", '\\"').replace("\u201d", '\\"')
    text = text.replace("\u2018", "'").replace("\u2019", "'")
    return text


def _backup_prd():
    if PRD_JSON.exists():
        shutil.copy2(PRD_JSON, PRD_JSON.with_suffix(".json.bak"))


def _validate_and_repair_prd():
    """校验并修复 prd.json，失败则从备份恢复"""
    if not PRD_JSON.exists():
        return
    raw = PRD_JSON.read_text(encoding="utf-8")
    try:
        data = json.loads(raw)
        if "userStories" in data:
            return
    except json.JSONDecodeError:
        pass
    print("   prd.json 格式异常，尝试自动修复...")
    try:
        data = json.loads(_sanitize_json_text(raw))
        if "userStories" in data:
            PRD_JSON.write_text(
                json.dumps(data, ensure_ascii=False, indent=2) + "\n",
                encoding="utf-8",
            )
            print("   prd.json 已自动修复")
            return
    except json.JSONDecodeError:
        pass
    bak = PRD_JSON.with_suffix(".json.bak")
    if bak.exists():
        shutil.copy2(bak, PRD_JSON)
        print("   prd.json 已从备份恢复")


def count_stories() -> int:
    """统计当前 prd.json 中的 US 数量"""
    try:
        raw = PRD_JSON.read_text(encoding="utf-8")
        try:
            data = json.loads(raw)
        except json.JSONDecodeError:
            data = json.loads(_sanitize_json_text(raw))
        return len(data.get("userStories", []))
    except Exception:
        return 0


def main():
    # 确定 PRD markdown 路径
    if len(sys.argv) > 1:
        prd_md_path = Path(sys.argv[1]).resolve()
    else:
        prd_md_path = find_prd_markdown()

    if not prd_md_path or not prd_md_path.exists():
        print("❌ 未找到 PRD 需求文档。")
        print("用法: python scripts/prd_refine.py <prd_markdown_path>")
        sys.exit(1)

    if not PRD_JSON.exists():
        print(f"❌ {PRD_JSON} 不存在，请先通过 ralph skill 生成初始 prd.json")
        sys.exit(1)

    print(f"📄 PRD 文档: {prd_md_path}")
    print(f"📋 prd.json: {PRD_JSON}")
    print(f"🔄 最大迭代: {MAX_ITERATIONS}")

    initial_count = count_stories()
    print(f"📊 初始 US 数量: {initial_count}")

    for i in range(1, MAX_ITERATIONS + 1):
        _backup_prd()
        before = count_stories()
        prompt = build_prompt(prd_md_path, i)
        success, output = run_cc_instance(prompt, i)
        _validate_and_repair_prd()

        after = count_stories()
        added = after - before

        print(f"\n--- 第 {i} 轮结果: ", end="")
        if added > 0:
            print(f"新增 {added} 个 US (共 {after} 个)")
        else:
            print(f"无新增 (共 {after} 个)")

        # 判断是否已完整
        if "COMPLETE: prd.json 已完整覆盖所有需求" in output:
            print("\n✅ prd.json 已完整!")
            break

        if added == 0 and success:
            print("\n✅ 未发现遗漏，prd.json 已完整!")
            break

        if not success:
            print(f"\n⚠️  第 {i} 轮执行失败，继续下一轮...")

        time.sleep(2)

    final_count = count_stories()
    total_added = final_count - initial_count
    print(f"\n{'='*60}")
    print(f"  完成! 初始 {initial_count} 个 US → 最终 {final_count} 个 US")
    if total_added > 0:
        print(f"  共补充 {total_added} 个 US")
    print(f"{'='*60}")


if __name__ == "__main__":
    main()
