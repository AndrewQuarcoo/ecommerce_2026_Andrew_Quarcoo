/* Studio Visio colour card. In the PHP build these rows come from a
   colours table (code, name, hex, collection). Studio Visio's own names
   and codes are used rather than Pantone's, whose numbers and names are
   licensed. */
export const COLLECTIONS = {
    'Warm Neutrals': [
        ['SV-101', 'Shea Butter', '#efe6d4'], ['SV-102', 'Harmattan Haze', '#e4d6bf'], ['SV-103', 'Cape Coast Sand', '#d8c3a0'],
        ['SV-104', 'Calico', '#f3efe6'], ['SV-105', 'Linen Thread', '#d9d2c3'],
    ],
    'Earth & Clay': [
        ['SV-201', 'Laterite', '#a8532f'], ['SV-202', 'Kumasi Clay', '#c27a55'], ['SV-203', 'Cocoa Bean', '#5a3a29'],
        ['SV-204', 'Kente Gold', '#d9a033'], ['SV-205', 'Sunset at Labadi', '#e08a5a'],
    ],
    'Greens': [
        ['SV-301', 'Aburi Fern', '#5f7a4a'], ['SV-302', 'Palm Frond', '#3f5e3a'], ['SV-303', 'Sage Market', '#a7b39a'],
        ['SV-304', 'Moringa', '#8c9f5c'], ['SV-305', 'Forest Reserve', '#2d4434'],
    ],
    'Blues': [
        ['SV-401', 'Volta Blue', '#2f5d7c'], ['SV-402', 'Labadi Surf', '#8fb8c9'], ['SV-403', 'Indigo Dye', '#2b3553'],
        ['SV-404', 'Morning Mist', '#c9d7dc'], ['SV-405', 'Lagoon', '#3f8a8c'],
    ],
    'Bold': [
        ['SV-501', 'Hibiscus', '#b23a48'], ['SV-502', 'Mango Ripe', '#f0a830'], ['SV-503', 'Plantain Leaf', '#4b8b3b'],
        ['SV-504', 'Charcoal Pot', '#33302e'], ['SV-505', 'Tro-tro Yellow', '#f2c230'],
    ],
};
export const ALL = Object.values(COLLECTIONS).flat().map(([code, name, hex]) => ({ code, name, hex }));
