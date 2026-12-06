import Flutter
import PDFKit
import UIKit
import Vision

@main
@objc class AppDelegate: FlutterAppDelegate, FlutterImplicitEngineDelegate {
  override func application(
    _ application: UIApplication,
    didFinishLaunchingWithOptions launchOptions: [UIApplication.LaunchOptionsKey: Any]?
  ) -> Bool {
    return super.application(application, didFinishLaunchingWithOptions: launchOptions)
  }

  func didInitializeImplicitFlutterEngine(_ engineBridge: FlutterImplicitEngineBridge) {
    GeneratedPluginRegistrant.register(with: engineBridge.pluginRegistry)

    if let registrar = engineBridge.pluginRegistry.registrar(forPlugin: "RichMountOcrPlugin") {
      let channel = FlutterMethodChannel(
        name: "ae.richmount.erp/ocr",
        binaryMessenger: registrar.messenger()
      )
      channel.setMethodCallHandler { call, result in
        guard call.method == "extractText",
              let args = call.arguments as? [String: Any],
              let path = args["path"] as? String else {
          result(nil)
          return
        }

        DispatchQueue.global(qos: .userInitiated).async {
          let text = Self.extractText(fromPath: path)
          DispatchQueue.main.async {
            result(text)
          }
        }
      }
    }
  }

  private static func extractText(fromPath path: String) -> String? {
    let url = URL(fileURLWithPath: path)
    if path.lowercased().hasSuffix(".pdf"), let doc = PDFDocument(url: url) {
      var pagesText: [String] = []
      let maxPages = min(doc.pageCount, 2)
      for idx in 0..<maxPages {
        if let str = doc.page(at: idx)?.string?.trimmingCharacters(in: .whitespacesAndNewlines),
           !str.isEmpty {
          pagesText.append(str)
        }
      }
      let combined = pagesText.joined(separator: "\n")
      if combined.replacingOccurrences(of: "\\s+", with: "", options: .regularExpression).count >= 25 {
        return combined
      }
      if let page = doc.page(at: 0) {
        let bounds = page.bounds(for: .mediaBox)
        let scale: CGFloat = 2.5
        let size = CGSize(width: bounds.width * scale, height: bounds.height * scale)
        let renderer = UIGraphicsImageRenderer(size: size)
        let rendered = renderer.image { ctx in
          UIColor.white.set()
          ctx.fill(CGRect(origin: .zero, size: size))
          ctx.cgContext.translateBy(x: 0, y: size.height)
          ctx.cgContext.scaleBy(x: scale, y: -scale)
          page.draw(with: .mediaBox, to: ctx.cgContext)
        }
        if let cgImage = rendered.cgImage {
          return recognizeText(in: cgImage)
        }
      }
      return nil
    }

    guard let image = UIImage(contentsOfFile: path), let cgImage = image.cgImage else {
      return nil
    }
    return recognizeText(in: cgImage)
  }

  private static func recognizeText(in cgImage: CGImage) -> String? {
    let request = VNRecognizeTextRequest()
    request.recognitionLevel = .accurate
    request.usesLanguageCorrection = true

    let handler = VNImageRequestHandler(cgImage: cgImage, options: [:])
    do {
      try handler.perform([request])
    } catch {
      return nil
    }

    guard let observations = request.results, !observations.isEmpty else {
      return nil
    }

    // Group observations into visual lines (higher Y is higher up in Vision normalized coords)
    struct LineItem {
      let text: String
      let midY: CGFloat
      let minX: CGFloat
    }

    let items: [LineItem] = observations.compactMap { obs in
      guard let candidate = obs.topCandidates(1).first else { return nil }
      let box = obs.boundingBox
      return LineItem(text: candidate.string, midY: box.midY, minX: box.minX)
    }.sorted { a, b in
      abs(a.midY - b.midY) > 0.012 ? a.midY > b.midY : a.minX < b.minX
    }

    var rows: [[LineItem]] = []
    for item in items {
      if var lastRow = rows.last, let refY = lastRow.first?.midY, abs(item.midY - refY) <= 0.012 {
        lastRow.append(item)
        rows[rows.count - 1] = lastRow
      } else {
        rows.append([item])
      }
    }

    let lines = rows.map { row in
      row.sorted { $0.minX < $1.minX }
        .map { $0.text }
        .joined(separator: " ")
    }
    let output = lines.joined(separator: "\n").trimmingCharacters(in: .whitespacesAndNewlines)
    return output.isEmpty ? nil : output
  }
}
