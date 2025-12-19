#!/usr/bin/env python3
"""
Convertir hojas de Excel a imágenes PNG
Usa openpyxl para leer Excel y pillow para generar imágenes

Uso: python excel_to_images.py <ruta_archivo> <directorio_salida>
"""

import sys
import json
from pathlib import Path

try:
    from openpyxl import load_workbook
    from openpyxl.drawing.image import Image as XLImage
    from PIL import Image, ImageDraw, ImageFont
    import io
except ImportError as e:
    print(json.dumps({"error": f"Módulo faltante: {e}"}))
    sys.exit(1)


def excel_to_images(excel_file, output_dir):
    """Convertir cada hoja de Excel a una imagen PNG"""

    try:
        # Verificar que el archivo existe
        excel_path = Path(excel_file)
        if not excel_path.exists():
            return {"error": f"Archivo no encontrado: {excel_file}"}

        # Crear directorio de salida
        output_path = Path(output_dir)
        output_path.mkdir(parents=True, exist_ok=True)

        # Cargar el workbook
        wb = load_workbook(excel_file, data_only=True)

        images = []

        # Procesar cada hoja
        for sheet_idx, sheet_name in enumerate(wb.sheetnames):
            ws = wb[sheet_name]

            # Determinar dimensiones usadas
            max_row = ws.max_row
            max_col = ws.max_column

            if max_row == 0 or max_col == 0:
                continue

            # Configuración de la imagen
            cell_width = 120  # píxeles por columna
            cell_height = 30  # píxeles por fila
            padding = 10
            header_height = 30

            img_width = (max_col * cell_width) + (padding * 2)
            img_height = (max_row * cell_height) + header_height + (padding * 2)

            # Crear imagen
            img = Image.new('RGB', (img_width, img_height), color='white')
            draw = ImageDraw.Draw(img)

            # Intentar usar una fuente, si no está disponible usar default
            try:
                font = ImageFont.truetype("arial.ttf", 9)
                header_font = ImageFont.truetype("arial.ttf", 10)
            except:
                font = ImageFont.load_default()
                header_font = font

            # Dibujar encabezado
            header_y = padding
            draw.rectangle(
                [(padding, header_y), (img_width - padding, header_y + header_height)],
                fill='#d3d3d3',
                outline='black'
            )

            draw.text(
                (padding + 10, header_y + 5),
                f"Hoja: {sheet_name}",
                fill='black',
                font=header_font
            )

            # Dibujar datos
            y = padding + header_height

            for row_idx, row in enumerate(ws.iter_rows(max_row=max_row, max_col=max_col), 1):
                x = padding

                for col_idx, cell in enumerate(row, 1):
                    # Dibujar celda
                    cell_x1 = x
                    cell_y1 = y
                    cell_x2 = x + cell_width
                    cell_y2 = y + cell_height

                    # Alternar color de fondo para legibilidad
                    if row_idx % 2 == 0:
                        bg_color = '#f5f5f5'
                    else:
                        bg_color = 'white'

                    draw.rectangle(
                        [(cell_x1, cell_y1), (cell_x2, cell_y2)],
                        fill=bg_color,
                        outline='#cccccc'
                    )

                    # Escribir valor
                    if cell.value is not None:
                        cell_text = str(cell.value)[:15]  # Limitar a 15 caracteres
                        draw.text(
                            (cell_x1 + 5, cell_y1 + 5),
                            cell_text,
                            fill='black',
                            font=font
                        )

                    x += cell_width

                y += cell_height

            # Guardar imagen
            img_filename = f"sheet_{sheet_idx + 1:03d}.png"
            img_path = output_path / img_filename
            img.save(img_path, 'PNG')
            images.append(img_filename)

        if not images:
            return {"error": "No se generaron imágenes (hojas vacías)"}

        return {
            "success": True,
            "images": images,
            "total_sheets": len(images)
        }

    except Exception as e:
        return {"error": f"Error al procesar Excel: {str(e)}"}


if __name__ == "__main__":
    if len(sys.argv) != 3:
        print(json.dumps({"error": "Uso: python excel_to_images.py <archivo> <output_dir>"}))
        sys.exit(1)

    excel_file = sys.argv[1]
    output_dir = sys.argv[2]

    result = excel_to_images(excel_file, output_dir)
    print(json.dumps(result))
