#!/usr/bin/env python3
"""
Ralph - 自主 AI Agent 循环执行器（含 Validator）
"""

import json
import shutil
import sys
import subprocess
import threading
import time
from pathlib import Path

import dashboard

# 配置
MAX_ITERATIONS = 50
TIMEOUT_SECONDS = 30 * 60
FIRST_TOKEN_TIMEOUT = 60    # 首字响应超时（秒）
IDLE_TIMEOUT = 600           # 持续无输出超时（秒）— npm install 等子命令可能跑数分钟
MAX_AGENT_ATTEMPTS = 5       # 单次 Agent 调用的最大尝试次数（首次 + 重试）
RETRY_BACKOFF_SECONDS = 3    # 重试之间的固定退避时长（秒）

# Agent 选择：支持 "claude"（默认）或 "codex"
# 用法：python ralph.py [codex]
AGENT = sys.argv[1] if len(sys.argv) > 1 else "claude"


def _resolve_exe(name: str) -> str:
    """
    解析可执行文件的完整路径，兼容 Windows .cmd/.bat。
    对于 .cmd 包装的 Node CLI（如 claude），直接返回 node + cli.js 路径，
    避免 Windows CMD 的 %* 参数传递破坏多行/特殊字符内容。
    """
    full = shutil.which(name)
    if not full:
        return name
    # 如果是 .cmd 文件，尝试解析出底层的 node + cli.js
    if full.lower().endswith((".cmd", ".bat")):
        cmd_dir = Path(full).parent
        # 常见 npm 全局安装布局: <prefix>/node_modules/<pkg>/cli.js
        # .cmd 文件内容格式: ... "%dp0%\node_modules\@xxx\yyy\cli.js" %*
        try:
            content = Path(full).read_text(encoding="utf-8", errors="replace")
            import re
            # 匹配 .cmd 中的 node_modules 路径
            m = re.search(r'node_modules[\\/].+?\.js', content)
            if m:
                cli_js = cmd_dir / m.group(0)
                if cli_js.exists():
                    return str(cli_js)
        except Exception:
            pass
    return full


def _get_node_exe() -> str:
    """获取 node 可执行文件路径"""
    return shutil.which("node") or "node"


def build_cmd(prompt: str) -> tuple[list[str], str | None]:
    """根据 AGENT 配置构建命令，使用 stream-json 实时输出。
    返回 (cmd_list, stdin_text)。对于 claude，prompt 通过 stdin 传递。
    """
    if AGENT == "codex":
        exe = _resolve_exe("codex")
        if exe.lower().endswith(".js"):
            return [_get_node_exe(), exe, "exec", "--dangerously-bypass-approvals-and-sandbox", prompt], None
        return [exe, "exec", "--dangerously-bypass-approvals-and-sandbox", prompt], None

    exe = _resolve_exe("claude")
    cmd_base = [_get_node_exe(), exe] if exe.lower().endswith(".js") else [exe]
    cmd = cmd_base + [
        "--print", "--dangerously-skip-permissions",
        "--output-format", "stream-json", "--verbose",
    ]
    return cmd, prompt


def parse_stream_line(line: str) -> str | None:
    """解析 stream-json 的一行，返回要显示的文本"""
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
            obj.get("result", "")[:500],
            "================================",
        ]
        return "\n".join(parts)

    return None

# 目录配置
SCRIPT_DIR = Path(__file__).parent.resolve()
PROJECT_ROOT = SCRIPT_DIR.parent.parent
CLAUDE_INSTRUCTION_FILE = SCRIPT_DIR / "DEVELOPER.md"
VALIDATOR_INSTRUCTION_FILE = SCRIPT_DIR / "VALIDATOR.md"
PRD_FILE = SCRIPT_DIR / "prd.json"
import re as _re


# ── prd.json 防腐与自修复 ──

def _sanitize_json_text(raw: str) -> str:
    """修复 LLM 常见的 JSON 格式错误（尾随逗号、BOM、中文引号）"""
    text = raw.lstrip("\ufeff")
    # 尾随逗号（最常见的 LLM JSON 错误）
    text = _re.sub(r",\s*([}\]])", r"\1", text)
    # 中文弯引号处理（两轮）：
    # 第一轮：结构位置的弯引号 → 直引号（用作 JSON 定界符的场景）
    text = _re.sub(r'(?<=[:,\[\{])\s*[\u201c\u201d]', ' "', text)
    text = _re.sub(r'[\u201c\u201d]\s*(?=[:,\]\}])', '"', text)
    # 第二轮：字符串值内部残留的弯引号 → 转义直引号
    text = text.replace("\u201c", '\\"').replace("\u201d", '\\"')
    text = text.replace("\u2018", "'").replace("\u2019", "'")
    return text


def _backup_prd() -> Path | None:
    """备份 prd.json → prd.json.bak"""
    if not PRD_FILE.exists():
        return None
    bak = PRD_FILE.with_suffix(".json.bak")
    shutil.copy2(PRD_FILE, bak)
    return bak


def _restore_prd() -> bool:
    """从 prd.json.bak 恢复"""
    bak = PRD_FILE.with_suffix(".json.bak")
    if bak.exists():
        shutil.copy2(bak, PRD_FILE)
        print("   prd.json 已从备份恢复")
        return True
    print("   无备份可用，无法恢复 prd.json")
    return False


def validate_and_repair_prd() -> bool:
    """校验 prd.json，尝试自动修复，失败则从备份恢复"""
    if not PRD_FILE.exists():
        return False
    raw = PRD_FILE.read_text(encoding="utf-8")
    # 尝试直接解析
    try:
        data = json.loads(raw)
        if "userStories" in data:
            return True
    except json.JSONDecodeError:
        pass
    # 尝试 sanitize 后解析
    print("   prd.json 格式异常，尝试自动修复...")
    try:
        data = json.loads(_sanitize_json_text(raw))
        if "userStories" in data:
            PRD_FILE.write_text(
                json.dumps(data, ensure_ascii=False, indent=2) + "\n",
                encoding="utf-8",
            )
            print("   prd.json 已自动修复")
            return True
    except json.JSONDecodeError as e:
        print(f"   自动修复失败: {e}")
    # 从备份恢复
    return _restore_prd()


def _load_prd() -> dict | None:
    """安全读取 prd.json，解析失败时自动 sanitize 兜底"""
    try:
        raw = PRD_FILE.read_text(encoding="utf-8")
        try:
            return json.loads(raw)
        except json.JSONDecodeError:
            return json.loads(_sanitize_json_text(raw))
    except Exception:
        return None


def _kill_process(process: subprocess.Popen) -> None:
    """安全终止子进程"""
    try:
        process.terminate()
        process.wait(timeout=5)
    except subprocess.TimeoutExpired:
        process.kill()
        process.wait()
    except Exception:
        pass


def run_cc_stream(cmd: list[str], label: str, total_timeout: int, stdin_text: str | None = None) -> str:
    """
    运行 CC 子进程并实时解析 stream-json 输出。
    用独立线程非阻塞读取 stdout，主循环检测超时。
    收到 result 消息后主动终止进程，不等 stdout EOF。

    返回: "ok" | "idle" | "timeout" | "error" | "api_error"
    """
    try:
        process = subprocess.Popen(
            cmd, cwd=str(PROJECT_ROOT),
            stdin=subprocess.PIPE if stdin_text else None,
            stdout=subprocess.PIPE, stderr=subprocess.STDOUT,
            text=True, encoding="utf-8", errors="replace"
        )
        if stdin_text:
            process.stdin.write(stdin_text)
            process.stdin.close()
    except Exception as e:
        print(f"\n❌ 启动进程失败: {e}")
        return "error"

    start_time = time.time()
    last_output_time = time.time()
    got_first_token = False
    got_result = False
    result_subtype = ""

    # 用线程非阻塞读取 stdout
    line_buffer = []
    read_finished = threading.Event()

    def _reader():
        try:
            for ln in process.stdout:
                line_buffer.append(ln)
        except Exception:
            pass
        read_finished.set()

    reader_thread = threading.Thread(target=_reader, daemon=True)
    reader_thread.start()

    try:
        while True:
            # 消费已缓冲的行
            while line_buffer:
                line = line_buffer.pop(0)
                last_output_time = time.time()
                got_first_token = True
                display = parse_stream_line(line.strip())
                if display:
                    print(display)
                # 检测 result 消息：CC 会话已结束
                try:
                    obj = json.loads(line.strip())
                    if obj.get("type") == "result":
                        got_result = True
                        result_subtype = obj.get("subtype", "")
                except (json.JSONDecodeError, ValueError):
                    pass

            # 收到 result 消息，主动结束
            if got_result:
                _kill_process(process)
                # subtype 为 success 正常返回，否则视为 API/模型错误
                if result_subtype == "success":
                    return "ok"
                print(f"\n⚠️  {label} 返回错误 (subtype: {result_subtype})")
                return "api_error"

            # 读取线程结束且缓冲区为空
            if read_finished.is_set() and not line_buffer:
                process.wait()
                return "ok"

            now = time.time()

            # 总时长超时
            if now - start_time > total_timeout:
                print(f"\n⚠️  {label} 总时长超时! 已运行 {int(now - start_time)} 秒")
                _kill_process(process)
                return "timeout"

            # 首字响应超时
            idle_sec = now - last_output_time
            if not got_first_token and idle_sec > FIRST_TOKEN_TIMEOUT:
                print(f"\n⚠️  {label} 首字响应超时! 等待 {int(idle_sec)} 秒无输出")
                _kill_process(process)
                return "idle"

            # 持续无输出超时
            if got_first_token and idle_sec > IDLE_TIMEOUT:
                print(f"\n⚠️  {label} 持续无输出超时! 已 {int(idle_sec)} 秒无响应")
                _kill_process(process)
                return "idle"

            time.sleep(0.1)

    except Exception as e:
        print(f"\n❌ {label} 错误: {e}")
        _kill_process(process)
        return "error"


def run_agent_with_retries(cmd, label: str, total_timeout: int, stdin_text: str | None = None) -> str:
    """
    封装 run_cc_stream 的多轮重试。
    返回:
      "ok"        — 任意一次成功
      "timeout"   — 总时长超时（不重试，交给上层处理）
      "error"     — 异常（不重试）
      "exhausted" — idle/api_error 重试耗尽，由调用方决定终止策略
    """
    max_retries = MAX_AGENT_ATTEMPTS - 1
    last_reason = ""
    for attempt in range(1, MAX_AGENT_ATTEMPTS + 1):
        attempt_label = label if attempt == 1 else f"{label} (重试 {attempt - 1}/{max_retries})"
        result = run_cc_stream(cmd, attempt_label, total_timeout, stdin_text)
        if result == "ok":
            if attempt > 1:
                print(f"\n✓ {label} 第 {attempt} 次尝试成功")
            return "ok"
        if result in ("timeout", "error"):
            return result
        last_reason = "模型无响应" if result == "idle" else "模型返回错误"
        if attempt < MAX_AGENT_ATTEMPTS:
            print(f"   🔄 {last_reason}，{RETRY_BACKOFF_SECONDS}s 后重试 ({attempt}/{max_retries})...")
            time.sleep(RETRY_BACKOFF_SECONDS)
    print(f"\n❌ {label} 连续 {MAX_AGENT_ATTEMPTS} 次失败 ({last_reason})")
    return "exhausted"


def run_developer(iteration: int) -> bool:
    """
    调用开发 Agent（含重试）。
    返回值：True=需要跳过本轮, False=正常完成
    """
    print(f"\n{'='*64}\n  迭代 {iteration}/{MAX_ITERATIONS}\n{'='*64}")

    if not CLAUDE_INSTRUCTION_FILE.exists():
        print(f"❌ 错误: {CLAUDE_INSTRUCTION_FILE} 不存在")
        return False

    prompt = CLAUDE_INSTRUCTION_FILE.read_text(encoding="utf-8")
    cmd, stdin_text = build_cmd(prompt)

    result = run_agent_with_retries(cmd, "开发 Agent", TIMEOUT_SECONDS, stdin_text)

    if result == "ok":
        print("\n✓ 开发迭代完成")
        return False
    if result == "timeout":
        print("   进程已终止，将在下一次迭代重试")
        return True
    if result == "exhausted":
        print("脚本终止！请检查网络或 API 状态。")
        sys.exit(2)
    return True


def run_validator(iteration: int) -> None:
    """调用 Validator Agent（含重试）"""
    print(f"\n{'='*64}\n  验证迭代 {iteration} - Validator 开始工作\n{'='*64}")

    if not VALIDATOR_INSTRUCTION_FILE.exists():
        print(f"⚠️  警告: {VALIDATOR_INSTRUCTION_FILE} 不存在，跳过验证")
        return

    prompt = VALIDATOR_INSTRUCTION_FILE.read_text(encoding="utf-8")
    cmd, stdin_text = build_cmd(prompt)

    result = run_agent_with_retries(cmd, "Validator", TIMEOUT_SECONDS * 2, stdin_text)

    if result == "ok":
        print("\n✓ 验证完成")
        return
    if result == "exhausted":
        print("脚本终止！请检查网络或 API 状态。")
        sys.exit(2)
    if result == "timeout":
        print("   Validator 进程已终止，跳过本次验证")
def get_current_story_id() -> str | None:
    """返回 prd.json 中第一个 passes=False 且 blocked=False 的 story ID"""
    prd = _load_prd()
    if prd is None:
        return None
    for story in prd.get("userStories", []):
        if not story.get("passes", False) and not story.get("blocked", False):
            return story.get("id")
    return None


def all_stories_resolved() -> bool:
    """检查 prd.json，判断是否所有 story 都已完成或被 blocked"""
    prd = _load_prd()
    if prd is None:
        print("   读取 prd.json 失败")
        return False
    for story in prd.get("userStories", []):
        if not story.get("passes", False) and not story.get("blocked", False):
            return False
    return True


def format_duration(seconds: float) -> str:
    """将秒数格式化为易读的时间字符串"""
    h = int(seconds // 3600)
    m = int((seconds % 3600) // 60)
    s = int(seconds % 60)
    if h > 0:
        return f"{h}小时 {m}分钟 {s}秒"
    elif m > 0:
        return f"{m}分钟 {s}秒"
    else:
        return f"{s}秒"


def main():
    """主函数"""
    print(f"启动 Ralph - 最大迭代次数: {MAX_ITERATIONS}")
    total_start_time = time.time()

    dashboard.start(max_iterations=MAX_ITERATIONS)

    for i in range(1, MAX_ITERATIONS + 1):
        try:
            # 第一步：调用开发 Agent
            _backup_prd()
            current_story = get_current_story_id()
            dashboard.set_state(iteration=i, phase="developing", current_story=current_story)
            timed_out = run_developer(i)

            # 开发 Agent 超时，跳过 Validator，直接进入下一次迭代重试
            if timed_out:
                dashboard.set_state(phase="idle")
                print("⏭️  开发 Agent 超时，跳过验证，下一次迭代继续开发...")
                time.sleep(2)
                continue

            validate_and_repair_prd()

            # 第二步：开发 Agent 正常完成，调用 Validator Agent
            _backup_prd()
            dashboard.set_state(phase="validating")
            run_validator(i)
            validate_and_repair_prd()

            # 第三步：检查是否全部完成（passes:true 或 blocked:true）
            dashboard.set_state(phase="idle")
            if all_stories_resolved():
                dashboard.set_state(phase="done")
                elapsed = time.time() - total_start_time
                print("✅ 所有任务已完成或已标记为 BLOCKED!")
                print(f"⏱️  总运行时间: {format_duration(elapsed)}")
                sys.exit(0)

        except KeyboardInterrupt:
            elapsed = time.time() - total_start_time
            print(f"\n\n⚠️  用户中断")
            print(f"⏱️  总运行时间: {format_duration(elapsed)}")
            sys.exit(130)

    elapsed = time.time() - total_start_time
    print(f"\n已达到最大迭代次数 ({MAX_ITERATIONS})")
    print(f"⏱️  总运行时间: {format_duration(elapsed)}")
    sys.exit(1)


if __name__ == "__main__":
    main()
