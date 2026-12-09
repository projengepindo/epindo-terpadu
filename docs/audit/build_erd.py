# -*- coding: utf-8 -*-
"""Generate ERD SVG diagrams and inject them into the audit HTML report."""
import re, html, io, os

BASE = os.path.dirname(os.path.abspath(__file__))
HTML_PATH = os.path.join(BASE, "EPINDO-Audit-Laporan.html")

def esc(s):
    return html.escape(str(s), quote=True)

def node_h(n):
    return 52 + 17 * (len(n["fields"]) - 1)

def render_node(n):
    x, y, w = n["x"], n["y"], n["w"]
    h = node_h(n)
    color = n.get("color", "#0f766e")
    cid = "clip_" + n["id"]
    out = []
    out.append(f'<clipPath id="{cid}"><rect x="{x}" y="{y}" width="{w}" height="{h}" rx="9"/></clipPath>')
    out.append(f'<g clip-path="url(#{cid})">')
    out.append(f'<rect x="{x}" y="{y}" width="{w}" height="{h}" fill="#ffffff"/>')
    out.append(f'<rect x="{x}" y="{y}" width="{w}" height="26" fill="{color}"/>')
    out.append('</g>')
    out.append(f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="9" fill="none" stroke="#94a3b8" stroke-width="1.2"/>')
    out.append(f'<text x="{x+11}" y="{y+18}" font-size="11.5" font-weight="700" fill="#ffffff" font-family="Segoe UI, Arial, sans-serif">{esc(n["title"])}</text>')
    fy = y + 41
    for (name, tag) in n["fields"]:
        tcol = {"PK": "#b45309", "FK": "#1d4ed8", "UQ": "#7c3aed", "*": "#b91c1c"}.get(tag, "#334155")
        spans = ""
        if tag:
            spans += f'<tspan fill="{tcol}" font-weight="700" font-size="8.5">{esc(tag)} </tspan>'
        spans += f'<tspan fill="#334155" font-size="10">{esc(name)}</tspan>'
        out.append(f'<text x="{x+11}" y="{fy}" font-family="Segoe UI, Arial, sans-serif">{spans}</text>')
        fy += 17
    return "".join(out)

def rect(n):
    return (n["x"], n["y"], n["w"], node_h(n))

def anchors(n):
    x, y, w, h = rect(n)
    return {
        "cx": x + w/2, "cy": y + h/2,
        "left": (x, y + h/2), "right": (x + w, y + h/2),
        "top": (x + w/2, y), "bottom": (x + w/2, y + h),
        "x": x, "y": y, "w": w, "h": h,
    }

def edge_points(a, b, mode, W, H):
    A, B = anchors(a), anchors(b)
    if mode == "h":
        if B["cx"] >= A["cx"]:
            return [A["right"], B["left"]]
        return [A["left"], B["right"]]
    if mode == "v":
        if B["cy"] >= A["cy"]:
            return [A["bottom"], B["top"]]
        return [A["top"], B["bottom"]]
    if mode == "L_v":
        if B["cy"] >= A["cy"]:
            mid = (A["bottom"][1] + B["top"][1]) / 2
            return [A["bottom"], (A["cx"], mid), (B["cx"], mid), B["top"]]
        mid = (A["top"][1] + B["bottom"][1]) / 2
        return [A["top"], (A["cx"], mid), (B["cx"], mid), B["bottom"]]
    if mode == "L_h":
        if B["cx"] >= A["cx"]:
            mid = (A["right"][0] + B["left"][0]) / 2
            return [A["right"], (mid, A["cy"]), (mid, B["cy"]), B["left"]]
        mid = (A["left"][0] + B["right"][0]) / 2
        return [A["left"], (mid, A["cy"]), (mid, B["cy"]), B["right"]]
    if mode == "margin_top":
        y = 14
        return [A["top"], (A["cx"], y), (B["cx"], y), B["top"]]
    if mode == "margin_bottom":
        y = H - 14
        return [A["bottom"], (A["cx"], y), (B["cx"], y), B["bottom"]]
    if mode == "margin_right":
        x = W - 14
        return [A["right"], (x, A["cy"]), (x, B["cy"]), B["right"]]
    if mode == "bottom_right":
        return [A["bottom"], (A["cx"], B["cy"]), B["right"]]
    raise ValueError(mode)

def render_edge(a, b, mode, W, H, dashed=False):
    pts = edge_points(a, b, mode, W, H)
    d = "M " + " L ".join(f"{p[0]:.1f} {p[1]:.1f}" for p in pts)
    dash = ' stroke-dasharray="6 4"' if dashed else ""
    return (f'<path d="{d}" fill="none" stroke="#64748b" stroke-width="1.6"{dash} '
            f'stroke-linejoin="round" stroke-linecap="round" marker-end="url(#arrow)"/>')

def render_diagram(nodes, edges, W, H):
    by_id = {n["id"]: n for n in nodes}
    parts = [f'<svg viewBox="0 0 {W} {H}" xmlns="http://www.w3.org/2000/svg" role="img">']
    parts.append('<defs><marker id="arrow" viewBox="0 0 10 10" refX="9" refY="5" markerWidth="7" markerHeight="7" orient="auto-start-reverse">'
                 '<path d="M 0 0 L 10 5 L 0 10 z" fill="#64748b"/></marker></defs>')
    # edges first (behind nodes)
    for e in edges:
        parts.append(render_edge(by_id[e["from"]], by_id[e["to"]], e["mode"], W, H, e.get("dash", False)))
    for n in nodes:
        parts.append(render_node(n))
    parts.append('</svg>')
    return "".join(parts)

# ---------------- Diagram 1: Organisasi, Pengguna & KPI ----------------
d1_nodes = [
    {"id":"divisions","title":"divisions","x":30,"y":30,"w":270,"color":"#0f766e","fields":[("id","PK"),("code",""),("name",""),("head_name","")]},
    {"id":"departments","title":"departments","x":350,"y":30,"w":270,"color":"#0f766e","fields":[("id","PK"),("division_id","FK"),("code",""),("name",""),("sales_target_annual","")]},
    {"id":"users","title":"users","x":670,"y":30,"w":270,"color":"#0f766e","fields":[("id","PK"),("role",""),("division_id","FK"),("department_id","FK"),("level","")]},
    {"id":"production_lines","title":"production_lines","x":30,"y":250,"w":270,"color":"#0f766e","fields":[("id","PK"),("code",""),("name",""),("erp_code",""),("erp_aliases","")]},
    {"id":"kpis","title":"kpis","x":350,"y":250,"w":270,"color":"#123a5c","fields":[("id","PK"),("department_id","FK"),("production_line_id","FK"),("code",""),("name",""),("weight","")]},
    {"id":"sales_target_monthly","title":"sales_target_monthly","x":670,"y":250,"w":270,"color":"#123a5c","fields":[("id","PK"),("department_id","FK"),("year",""),("month",""),("target_value","")]},
    {"id":"kpi_periods","title":"kpi_periods","x":30,"y":500,"w":270,"color":"#123a5c","fields":[("id","PK"),("year",""),("month",""),("status","")]},
    {"id":"kpi_targets","title":"kpi_targets","x":350,"y":500,"w":270,"color":"#123a5c","fields":[("id","PK"),("kpi_id","FK"),("kpi_period_id","FK"),("target_value","")]},
    {"id":"kpi_actuals","title":"kpi_actuals","x":670,"y":500,"w":270,"color":"#123a5c","fields":[("id","PK"),("kpi_id","FK"),("kpi_period_id","FK"),("submitted_by","FK"),("reviewed_by","FK"),("status","")]},
]
d1_edges = [
    {"from":"divisions","to":"departments","mode":"h"},
    {"from":"departments","to":"users","mode":"h"},
    {"from":"departments","to":"kpis","mode":"v"},
    {"from":"production_lines","to":"kpis","mode":"h"},
    {"from":"departments","to":"sales_target_monthly","mode":"L_v"},
    {"from":"kpis","to":"kpi_targets","mode":"v"},
    {"from":"kpi_periods","to":"kpi_targets","mode":"h"},
    {"from":"kpis","to":"kpi_actuals","mode":"L_v"},
    {"from":"kpi_periods","to":"kpi_actuals","mode":"margin_bottom"},
    {"from":"users","to":"kpi_actuals","mode":"margin_right","dash":True},
]

# ---------------- Diagram 2: Integrasi & Audit ----------------
d2_nodes = [
    {"id":"users2","title":"users","x":30,"y":30,"w":270,"color":"#0f766e","fields":[("id","PK"),("name",""),("role","")]},
    {"id":"audit_logs","title":"audit_logs","x":350,"y":30,"w":270,"color":"#7c3aed","fields":[("id","PK"),("user_id","FK"),("repair_order_id",""),("action",""),("model_type","")]},
    {"id":"master_sync_logs","title":"master_sync_logs","x":670,"y":30,"w":270,"color":"#7c3aed","fields":[("id","PK"),("synced_by","FK"),("status",""),("synced_at","")]},
    {"id":"kpis2","title":"kpis","x":30,"y":250,"w":270,"color":"#123a5c","fields":[("id","PK"),("code",""),("name","")]},
    {"id":"erp_metric_mappings","title":"erp_metric_mappings","x":350,"y":250,"w":270,"color":"#7c3aed","fields":[("id","PK"),("kpi_id","FK"),("code",""),("source_type",""),("api_endpoint","")]},
    {"id":"integration_sources","title":"integration_sources","x":670,"y":250,"w":270,"color":"#7c3aed","fields":[("id","PK"),("name",""),("type",""),("token_hash","")]},
    {"id":"integration_logs","title":"integration_logs","x":670,"y":450,"w":270,"color":"#7c3aed","fields":[("id","PK"),("integration_source_id","FK"),("status",""),("records_affected","")]},
]
d2_edges = [
    {"from":"users2","to":"audit_logs","mode":"h"},
    {"from":"users2","to":"master_sync_logs","mode":"margin_top","dash":True},
    {"from":"kpis2","to":"erp_metric_mappings","mode":"h"},
    {"from":"integration_sources","to":"integration_logs","mode":"v"},
]

# ---------------- Diagram 3: Proses Bisnis & Operator ----------------
d3_nodes = [
    {"id":"parts","title":"parts","x":30,"y":30,"w":270,"color":"#b45309","fields":[("id","PK"),("code",""),("name",""),("customer_id","*"),("dm2_per_unit",""),("status","")]},
    {"id":"production_trials","title":"production_trials","x":350,"y":30,"w":270,"color":"#b45309","fields":[("id","PK"),("part_id","FK"),("production_line_id","FK"),("trial_date",""),("qcpc_status",""),("barcode","")]},
    {"id":"surat_jalans","title":"surat_jalans","x":670,"y":30,"w":270,"color":"#b45309","fields":[("id","PK"),("part_id","FK"),("production_trial_id","FK"),("created_by","FK"),("number",""),("status","")]},
    {"id":"part_returns","title":"part_returns","x":350,"y":250,"w":270,"color":"#b45309","fields":[("id","PK"),("surat_jalan_id","FK"),("part_id","FK"),("received_by","FK"),("ng_type",""),("status","")]},
    {"id":"operator_entries","title":"operator_entries","x":30,"y":250,"w":270,"color":"#0f766e","fields":[("id","PK"),("department_id","FK"),("created_by","FK"),("section",""),("status",""),("locked_at","")]},
    {"id":"operator_entry_revisions","title":"operator_entry_revisions","x":30,"y":450,"w":270,"color":"#0f766e","fields":[("id","PK"),("operator_entry_id","FK"),("edited_by","FK"),("reason",""),("old_data",""),("new_data","")]},
]
d3_edges = [
    {"from":"parts","to":"production_trials","mode":"h"},
    {"from":"production_trials","to":"surat_jalans","mode":"h"},
    {"from":"parts","to":"surat_jalans","mode":"margin_top"},
    {"from":"parts","to":"part_returns","mode":"L_v"},
    {"from":"surat_jalans","to":"part_returns","mode":"bottom_right"},
    {"from":"operator_entries","to":"operator_entry_revisions","mode":"v"},
]

# ---------------- Diagram 4: OPAC / OEE ----------------
d4_nodes = [
    {"id":"opac_plans","title":"opac_plans","x":30,"y":30,"w":270,"color":"#0369a1","fields":[("id","PK"),("year",""),("period_label",""),("planned_hours_per_month",""),("active_headcount","")]},
    {"id":"opac_items","title":"opac_items","x":350,"y":30,"w":270,"color":"#0369a1","fields":[("id","PK"),("opac_plan_id","FK"),("section_code",""),("production_line",""),("monthly_targets","")]},
    {"id":"opac_cost_downs","title":"opac_cost_downs","x":670,"y":30,"w":270,"color":"#0369a1","fields":[("id","PK"),("opac_plan_id","FK"),("created_by","FK"),("month",""),("line",""),("saving_juta","")]},
    {"id":"opac_five_s_audits","title":"opac_five_s_audits","x":30,"y":250,"w":270,"color":"#0369a1","fields":[("id","PK"),("opac_plan_id","FK"),("month",""),("line",""),("avg_score","")]},
    {"id":"opac_safety_records","title":"opac_safety_records","x":350,"y":250,"w":270,"color":"#0369a1","fields":[("id","PK"),("opac_plan_id","FK"),("month",""),("line",""),("safety_score_pct","")]},
    {"id":"opac_suggestions","title":"opac_suggestions","x":670,"y":250,"w":270,"color":"#0369a1","fields":[("id","PK"),("opac_plan_id","FK"),("month",""),("line",""),("status","")]},
    {"id":"master_line_metrics","title":"master_line_metrics","x":350,"y":450,"w":270,"color":"#0f766e","fields":[("id","PK"),("year",""),("month",""),("line",""),("qcpc_overall_pct","")]},
]
d4_edges = [
    {"from":"opac_plans","to":"opac_items","mode":"h"},
    {"from":"opac_plans","to":"opac_cost_downs","mode":"margin_top"},
    {"from":"opac_plans","to":"opac_five_s_audits","mode":"v"},
    {"from":"opac_plans","to":"opac_safety_records","mode":"L_v"},
    {"from":"opac_plans","to":"opac_suggestions","mode":"L_v"},
]

# ---------------- Diagram 5: Loading & Checksheet ----------------
d5_nodes = [
    {"id":"loading_shifts","title":"loading_shifts","x":30,"y":30,"w":300,"color":"#0f766e","fields":[("id","PK"),("line",""),("shift_code",""),("shift_date",""),("target_dm","")]},
    {"id":"loading_items","title":"loading_items","x":380,"y":30,"w":300,"color":"#0f766e","fields":[("id","PK"),("loading_shift_id","FK"),("line",""),("nama_part",""),("luas_dm","")]},
    {"id":"line_checksheet_entries","title":"line_checksheet_entries","x":730,"y":30,"w":240,"color":"#0369a1","fields":[("id","PK"),("line",""),("check_date",""),("category",""),("status","")]},
]
d5_edges = [
    {"from":"loading_shifts","to":"loading_items","mode":"h"},
]

# ---------------- Diagram 6: Repair Order ----------------
d6_nodes = [
    {"id":"repair_orders","title":"repair_orders","x":365,"y":30,"w":270,"color":"#b91c1c","fields":[("id","PK"),("nomor",""),("requester_id","FK"),("diminta_by","FK"),("diperiksa_by","FK"),("diterima_by","FK"),("status","")]},
    {"id":"repair_order_jobs","title":"repair_order_jobs","x":30,"y":270,"w":270,"color":"#b91c1c","fields":[("id","PK"),("repair_order_id","FK"),("jenis_pekerjaan",""),("target_date","")]},
    {"id":"repair_order_spareparts","title":"repair_order_spareparts","x":350,"y":270,"w":270,"color":"#b91c1c","fields":[("id","PK"),("repair_order_id","FK"),("nama_sparepart",""),("jumlah","")]},
    {"id":"repair_order_photos","title":"repair_order_photos","x":670,"y":270,"w":270,"color":"#b91c1c","fields":[("id","PK"),("repair_order_id","FK"),("uploaded_by","FK"),("category",""),("file_path","")]},
    {"id":"repair_order_workers","title":"repair_order_workers","x":190,"y":470,"w":270,"color":"#b91c1c","fields":[("id","PK"),("repair_order_id","FK"),("slot",""),("nama",""),("signed","")]},
    {"id":"repair_order_reschedules","title":"repair_order_reschedules","x":510,"y":470,"w":270,"color":"#b91c1c","fields":[("id","PK"),("repair_order_id","FK"),("old_date",""),("new_date",""),("status","")]},
]
d6_edges = [
    {"from":"repair_orders","to":"repair_order_jobs","mode":"L_v"},
    {"from":"repair_orders","to":"repair_order_spareparts","mode":"v"},
    {"from":"repair_orders","to":"repair_order_photos","mode":"L_v"},
    {"from":"repair_orders","to":"repair_order_workers","mode":"L_v"},
    {"from":"repair_orders","to":"repair_order_reschedules","mode":"L_v"},
]

diagrams = {
    "ERD1": render_diagram(d1_nodes, d1_edges, 1000, 670),
    "ERD2": render_diagram(d2_nodes, d2_edges, 1000, 560),
    "ERD3": render_diagram(d3_nodes, d3_edges, 1000, 620),
    "ERD4": render_diagram(d4_nodes, d4_edges, 1000, 600),
    "ERD5": render_diagram(d5_nodes, d5_edges, 1000, 210),
    "ERD6": render_diagram(d6_nodes, d6_edges, 1000, 640),
}

with io.open(HTML_PATH, "r", encoding="utf-8") as f:
    content = f.read()

for key, svg in diagrams.items():
    token = "<!--" + key + "-->"
    if token not in content:
        raise SystemExit("Token not found: " + token)
    content = content.replace(token, svg)

with io.open(HTML_PATH, "w", encoding="utf-8") as f:
    f.write(content)

print("ERD injected. HTML size:", len(content), "chars")
for key, svg in diagrams.items():
    print(key, "svg chars:", len(svg))
