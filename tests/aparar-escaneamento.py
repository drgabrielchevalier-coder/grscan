"""Apara um escaneamento intraoral como modelo de laboratório: tira base/paredes, corta a gengiva
numa linha suave a distância uniforme dos dentes. Os dentes não são alterados."""
import sys, numpy as np, trimesh
from scipy import ndimage as nd
arq, lado, saida = sys.argv[1], sys.argv[2], sys.argv[3]
GENG = float(sys.argv[4]) if len(sys.argv) > 4 else 3.0   # faixa de gengiva além dos dentes (mm, vista oclusal)
ALT = float(sys.argv[5]) if len(sys.argv) > 5 else 11.0   # altura máxima a partir das pontas dos dentes (mm)
m = trimesh.load(arq, process=True)
# 1) base e paredes do modelo: triângulos longos + componentes pequenos
v, f = m.vertices, m.faces
e = np.max([np.linalg.norm(v[f[:, a]] - v[f[:, b]], axis=1) for a, b in ((0, 1), (1, 2), (0, 2))], axis=0)
m.update_faces(e < 1.6); m.remove_unreferenced_vertices()
comp = m.split(only_watertight=False); m = max(comp, key=lambda c: len(c.faces))
v = m.vertices; sgn = 1 if lado == "inf" else -1           # inferior: dentes para +z; superior: para -z
z = v[:, 2] * sgn
# 2) mapa de altura vista de cima (1 cel = 0,25 mm)
R = 0.25; x0, y0 = v[:, 0].min() - 10, v[:, 1].min() - 10
ix = ((v[:, 0] - x0) / R).astype(int); iy = ((v[:, 1] - y0) / R).astype(int)
H = np.full((ix.max() + 41, iy.max() + 41), -np.inf); np.maximum.at(H, (ix, iy), z)
ok = np.isfinite(H)
# plano oclusal: ajusta um plano às células mais altas (pontas dos dentes)
xs, ys = np.nonzero(ok); hs = H[ok]; alto = hs > np.percentile(hs, 80)
A = np.c_[xs[alto], ys[alto], np.ones(alto.sum())]; coef = np.linalg.lstsq(A, hs[alto], rcond=None)[0]
gx, gy = np.indices(H.shape); P = coef[0] * gx + coef[1] * gy + coef[2]
dentes = ok & (H > P - 5.0)
dentes = nd.binary_opening(dentes, iterations=2)
lab = nd.label(dentes)[0]; tam = np.bincount(lab.ravel()); tam[0] = 0
dentes = np.isin(lab, np.nonzero(tam > tam.max() * 0.02)[0])
mask = nd.binary_dilation(dentes, iterations=int(GENG / R))
if lado == "sup": mask = nd.binary_fill_holes(nd.binary_closing(mask, iterations=int(4 / R)))   # mantém o palato
mask = nd.gaussian_filter(mask.astype(float), 1.5 / R) > 0.5                                   # contorno suave
# 3) corte: dentro do contorno e até ALT mm abaixo do plano oclusal
cf = v[m.faces].mean(axis=1)
cix = ((cf[:, 0] - x0) / R).astype(int); ciy = ((cf[:, 1] - y0) / R).astype(int)
dentro = mask[cix, ciy]; pz = coef[0] * cix + coef[1] * ciy + coef[2]
m.update_faces(dentro); m.remove_unreferenced_vertices()
comp = m.split(only_watertight=False); m = max(comp, key=lambda c: len(c.faces))
# suaviza o contorno (só os vértices da borda, que ficam na gengiva, longe dos dentes)
def suavizar_borda(m, voltas=25):
    ed = m.edges_sorted; u, cnt = np.unique(ed, axis=0, return_counts=True); bd = u[cnt == 1]
    viz = {}
    for a2, b2 in bd: viz.setdefault(a2, []).append(b2); viz.setdefault(b2, []).append(a2)
    idx = np.array([k for k, l in viz.items() if len(l) == 2]); nb = np.array([viz[k] for k in idx])
    V = m.vertices.copy()
    for _ in range(voltas): V[idx] = 0.5 * V[idx] + 0.25 * (V[nb[:, 0]] + V[nb[:, 1]])
    m.vertices = V
suavizar_borda(m)
# corte reto e exato ALT mm abaixo do plano oclusal (fatiando os triângulos, sem serrilhado)
a_, b_ = coef[0] / R, coef[1] / R
d_ = coef[2] - coef[0] * x0 / R - coef[1] * y0 / R - ALT
V = m.vertices.copy(); F = m.faces
g = sgn * V[:, 2] - (a_ * V[:, 0] + b_ * V[:, 1] + d_)          # >0 fica; <0 sai
fora = g < 0
m.update_faces(~fora[F].all(axis=1))                            # tira as faces inteiramente abaixo do corte
F = m.faces; usados = np.unique(F); proj = usados[fora[usados]]
V[proj, 2] = sgn * (a_ * V[proj, 0] + b_ * V[proj, 1] + d_)     # leva à linha de corte (só vértices da borda)
m.vertices = V; m.remove_unreferenced_vertices()
comp = m.split(only_watertight=False); m = max(comp, key=lambda c: len(c.faces))
suavizar_borda(m, 6)
m.export(saida); print(lado, "faces", len(m.faces))
