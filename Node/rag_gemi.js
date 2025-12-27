import { createRequire } from "module";
import fs from "fs";
import dotenv from "dotenv";
dotenv.config();
import { ChatGoogleGenerativeAI } from "@langchain/google-genai";

const require = createRequire(import.meta.url);
const pdfParse = require("pdf-parse");

async function extractSkillsFromCV() {
	const pdfPath = "./CV-Mostafa-Hatem.pdf";
	const pdfBuffer = fs.readFileSync(pdfPath);
	const pdfData = await pdfParse(pdfBuffer);

	console.log("PDF loaded successfully\n");

	const apiKey = process.env.API_KEY;
	const model = new ChatGoogleGenerativeAI({
		apiKey: apiKey,
		model: "gemini-2.5-flash",
		temperature: 0.3,
		maxOutputTokens: 4096,
	});

	const question = "List all skills?";
	const prompt = `Based on the following CV content, list ALL the skills mentioned. Be comprehensive and include technical skills, soft skills, programming languages, frameworks, tools, and any other competencies.

CV Content:
${pdfData.text}

Question: ${question}

Answer: Please provide a complete list of all skills found in the CV. Don't miss any skill, even if it appears minor.`;

	console.log("Extracting skills from CV...\n");
	const response = await model.invoke(prompt);

	console.log("=".repeat(80));
	console.log("Question:", question);
	console.log("=".repeat(80));
	console.log(response.content);
	console.log("=".repeat(80));
}

extractSkillsFromCV().catch(console.error);
